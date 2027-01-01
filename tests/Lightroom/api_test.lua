local T = require('test_helper')
local Api = require('FtdskApi')
local Json = require('FtdskJson')

local function headerValue(headers, name)
    local target = name:lower()
    for _, h in ipairs(headers or {}) do
        if h.field and h.field:lower() == target then return h.value end
    end
    return nil
end

local function makeMockClient(handlers, opts)
    opts = opts or {}
    local calls, sleeps = {}, {}
    local transport = {
        request = function(method, url, headers, body)
            calls[#calls + 1] = { kind = 'request', method = method, url = url, headers = headers, body = body }
            return handlers.request(#calls, method, url, headers, body)
        end,
        putFile = function(url, headers, path, size)
            calls[#calls + 1] = { kind = 'put', url = url, headers = headers, path = path, size = size }
            return handlers.put(#calls, url, headers, path, size)
        end,
    }
    local client = Api.new({
        baseUrl = opts.baseUrl or 'https://ftd.sk',
        token = opts.token or 'secret-token-xyz',
        language = opts.language or 'en',
        transport = transport,
        sleep = function(sec) sleeps[#sleeps + 1] = sec end,
        sha256File = opts.sha256File or function() return string.rep('a', 64) end,
        maxRetries = opts.maxRetries or 3,
        maxUploadCycles = opts.maxUploadCycles or 3,
    })
    return client, calls, sleeps
end

local tests = {
    {
        name = 'normalizes base urls and compares versions',
        fn = function()
            T.assertEqual(Api.normalizeBaseUrl('https://ftd.sk'), 'https://ftd.sk/api/v1')
            T.assertEqual(Api.normalizeBaseUrl(' https://ftd.sk/// '), 'https://ftd.sk/api/v1')
            T.assertEqual(Api.normalizeBaseUrl('HTTPS://FTDSK.COM/'), 'https://ftdsk.com/api/v1')
            T.assertEqual(Api.normalizeBaseUrl('HTTP://LOCALHOST:8000/'), 'http://localhost:8000/api/v1')
            T.assertEqual(Api.normalizeBaseUrl('http://localhost:8000/api/v1/'), 'http://localhost:8000/api/v1')
            T.assertEqual(Api.compareVersion('0.1.0', '0.1.0'), 0)
            T.assertEqual(Api.compareVersion('0.2.0', '0.10.0'), -1)
            T.assertEqual(Api.checkPluginVersion('0.0.9', { minimum_version = '0.1.0', latest_version = '0.2.0' }), 'blocked')
            T.assertEqual(Api.checkPluginVersion('0.1.0', { minimum_version = '0.1.0', latest_version = '0.2.0' }), 'update_available')
            T.assertEqual(Api.checkPluginVersion('0.2.0', { minimum_version = '0.1.0', latest_version = '0.2.0' }), 'ok')
        end,
    },
    {
        name = 'validates server urls allowing https and local http only',
        fn = function()
            local valid = {
                'https://ftdsk.com',
                'https://ftdsk.com/',
                '  HTTPS://FTDSK.COM:8443/api/v1/  ',
                'https://localhost:8443',
                'https://[::1]:8443',
                'http://localhost',
                'http://localhost:8000',
                'http://localhost:8000/api/v1/',
                'http://LOCALHOST:8000',
                'http://127.0.0.1',
                'http://127.0.0.1:8000',
                'http://127.0.0.1:8000/api/v1',
            }
            for _, url in ipairs(valid) do
                local okUrl, err = Api.validateServerUrl(url, 'en')
                T.assertNotNil(okUrl, 'expected valid: ' .. url)
                T.assertNil(err, 'unexpected error: ' .. url)
            end

            local invalid = {
                'http://ftdsk.com',
                'http://ftd.sk',
                'http://example.com:8000',
                'http://192.168.1.10:8000',
                'http://127.0.0.2:8000',
                'http://0.0.0.0:8000',
                'http://[::1]:8000',
                'http://localhost.evil.com',
                'http://127.0.0.1.evil.com',
                'http://sub.localhost',
                'http://localhost@evil.com',
                'https://user:pass@ftdsk.com',
                'http://localhost?evil=1',
                'http://localhost#evil',
                'http://localhost\\evil',
                'ftdsk.com',
                'ftp://ftdsk.com',
                'https://',
                'https:///api/v1',
                'https://ftdsk.com:abc',
                'https://ftdsk.com:0',
                'https://ftdsk.com:70000',
                'https://ftdsk.com:',
                'https://-bad.com',
                'https://ftdsk.com/a b',
                'https://[:]/',
                'https://[a::b::c]/',
                '',
                '   ',
            }
            for _, url in ipairs(invalid) do
                for _, lang in ipairs({ 'en', 'lt' }) do
                    local okUrl, err = Api.validateServerUrl(url, lang)
                    T.assertNil(okUrl, 'expected invalid (' .. lang .. '): ' .. url)
                    T.assertNotNil(err, 'expected error (' .. lang .. '): ' .. url)
                    T.assertNotNil(err:find('https://', 1, true), 'missing https:// in ' .. err)
                    T.assertNotNil(err:find('localhost', 1, true), 'missing localhost in ' .. err)
                    T.assertNotNil(err:find('127.0.0.1', 1, true), 'missing 127.0.0.1 in ' .. err)
                end
            end

            local called = false
            local ok, newErr = pcall(Api.new, {
                baseUrl = 'http://evil.com',
                token = 'tok',
                transport = {
                    request = function() called = true end,
                    putFile = function() called = true end,
                },
            })
            T.assertEqual(ok, false)
            T.assertNotNil(tostring(newErr):find('https://', 1, true))
            T.assertEqual(called, false)
        end,
    },
    {
        name = 'sends bearer token and language on GET /me',
        fn = function()
            local client, calls = makeMockClient({
                request = function()
                    return Json.encode({ plus_active = true, file_limit_bytes = 26214400, plugin = { minimum_version = '0.1.0', latest_version = '0.1.0' } }), { status = 200 }
                end,
            }, { baseUrl = 'http://localhost:8000/', language = 'lt' })
            local res, err = client:me()
            T.assertNil(err)
            T.assertEqual(res.plus_active, true)
            T.assertEqual(calls[1].url, 'http://localhost:8000/api/v1/me')
            T.assertEqual(headerValue(calls[1].headers, 'Authorization'), 'Bearer secret-token-xyz')
            T.assertEqual(headerValue(calls[1].headers, 'Accept-Language'), 'lt')
        end,
    },
    {
        name = 'retries 429 with Retry-After and 5xx without JSON, does not retry 401/403/422',
        fn = function()
            local n = 0
            local client, calls, sleeps = makeMockClient({
                request = function()
                    n = n + 1
                    if n == 1 then return '{"error":"rate_limited"}', { status = 429, { field = 'Retry-After', value = '7' } } end
                    if n == 2 then return 'Bad Gateway', { status = 502 } end
                    return '{"albums":[]}', { status = 200 }
                end,
            })
            local res, err = client:listAlbums()
            T.assertNil(err)
            T.assertEqual(#calls, 3)
            T.assertEqual(sleeps[1], 7)
            T.assertEqual(sleeps[2], 2)
            T.assertEqual(#res.albums, 0)

            local c2, calls2 = makeMockClient({
                request = function() return '{"error":"unauthorized","message":"Bad token"}', { status = 401 } end,
            })
            local r2, e2 = c2:me()
            T.assertNil(r2)
            T.assertEqual(e2.status, 401)
            T.assertEqual(#calls2, 1)
            T.assertNotContains(e2.message, 'secret-token-xyz')
        end,
    },
    {
        name = 'uploads 3-step without Authorization on PUT and preserves upload headers',
        fn = function()
            local client, calls = makeMockClient({
                request = function(_, _, url, _, body)
                    if url:match('/uploads$') then
                        return Json.encode({
                            photo_id = '01A', name = 'IMG_1 (2).jpg', state = 'uploading',
                            upload = { url = 'https://s3.example/key?sig=1', headers = { ['If-None-Match'] = '*', Authorization = 'leak' } },
                        }), { status = 201 }
                    end
                    T.assertEqual(body, '{}')
                    return Json.encode({ photo_id = '01A', name = 'IMG_1 (2).jpg', state = 'processing' }), { status = 200 }
                end,
                put = function() return '', { status = 200 } end,
            })
            local res, err = client:uploadPhoto('alb1', { name = 'IMG_1.jpg', size = 1234, path = '/tmp/a.jpg' })
            T.assertNil(err)
            T.assertEqual(res.photo_id, '01A')
            T.assertEqual(res.name, 'IMG_1 (2).jpg')
            T.assertEqual(res.uploaded, true)
            T.assertEqual(#calls, 3)
            T.assertNil(headerValue(calls[2].headers, 'Authorization'))
            T.assertEqual(headerValue(calls[2].headers, 'If-None-Match'), '*')
        end,
    },
    {
        name = 'skips PUT and complete when upload is null',
        fn = function()
            local client, calls = makeMockClient({
                request = function()
                    return Json.encode({ photo_id = '01B', name = 'IMG_1.jpg', state = 'ready', upload = Json.NULL }), { status = 200 }
                end,
                put = function() error('PUT must not be called') end,
            })
            local res, err = client:uploadPhoto('alb1', { name = 'IMG_1.jpg', size = 1234, path = '/tmp/a.jpg' })
            T.assertNil(err)
            T.assertEqual(res.photo_id, '01B')
            T.assertEqual(res.uploaded, false)
            T.assertEqual(#calls, 1)
        end,
    },
    {
        name = 'handles PUT 412 with sha256 on complete and retries on 409 checksum_mismatch',
        fn = function()
            local step1Count, completeCount = 0, 0
            local client, calls = makeMockClient({
                request = function(_, _, url, _, body)
                    if url:match('/uploads$') then
                        step1Count = step1Count + 1
                        return Json.encode({
                            photo_id = '01P' .. step1Count, name = 'a.jpg', state = 'uploading',
                            upload = { url = 'https://s3.example/p' .. step1Count, headers = {} },
                        }), { status = 201 }
                    end
                    completeCount = completeCount + 1
                    local decoded = Json.decode(body)
                    if completeCount == 1 then
                        T.assertEqual(decoded.sha256, string.rep('a', 64))
                        return '{"error":"checksum_mismatch","message":"mismatch"}', { status = 409 }
                    end
                    T.assertNil(decoded.sha256)
                    return Json.encode({ photo_id = '01P2', name = 'a.jpg', state = 'processing' }), { status = 200 }
                end,
                put = function()
                    return '', { status = (completeCount == 0) and 412 or 200 }
                end,
            })
            local res, err = client:uploadPhoto('alb1', { name = 'a.jpg', size = 500, path = '/tmp/a.jpg' })
            T.assertNil(err)
            T.assertEqual(res.photo_id, '01P2')
            T.assertEqual(step1Count, 2)
            T.assertEqual(#calls, 6)
        end,
    },
    {
        name = 'restarts from step 1 on interrupted PUT and retries 422 upload_failed',
        fn = function()
            local attempt = 0
            local client, calls, sleeps = makeMockClient({
                request = function(_, _, url)
                    if url:match('/uploads$') then
                        attempt = attempt + 1
                        return Json.encode({
                            photo_id = '01R' .. attempt, name = 'a.jpg', state = 'uploading',
                            upload = { url = 'https://s3.example/r', headers = {} },
                        }), { status = 201 }
                    end
                    if attempt == 2 then
                        return '{"error":"upload_failed","message":"missing"}', { status = 422 }
                    end
                    return Json.encode({ photo_id = '01R3', name = 'a.jpg', state = 'processing' }), { status = 200 }
                end,
                put = function()
                    if attempt == 1 then return nil, nil, 'connection reset' end
                    return '', { status = 200 }
                end,
            })
            local res, err = client:uploadPhoto('alb1', { name = 'a.jpg', size = 500, path = '/tmp/a.jpg' })
            T.assertNil(err)
            T.assertEqual(res.photo_id, '01R3')
            T.assertEqual(#sleeps, 1)
            T.assertEqual(#calls, 8)
        end,
    },
    {
        name = 'republish skips upload when sha256 matches and upload is null',
        fn = function()
            local client, calls = makeMockClient({
                request = function()
                    return Json.encode({ photo_id = '01SAME', name = 'a.jpg', state = 'ready', upload = Json.NULL }), { status = 200 }
                end,
                put = function() error('unexpected PUT') end,
            })
            local res, err = client:uploadPhoto('alb1', { name = 'a.jpg', size = 100, path = '/tmp/a.jpg', replace_photo_id = '01OLD' })
            T.assertNil(err)
            T.assertEqual(res.photo_id, '01SAME')
            T.assertEqual(res.uploaded, false)
            T.assertEqual(#calls, 1)
        end,
    },
    {
        name = 'republishes with replace_photo_id, saves new photo_id, and falls back on 404',
        fn = function()
            local client, calls = makeMockClient({
                request = function(_, _, url, _, body)
                    local req = Json.decode(body)
                    if url:match('/uploads$') then
                        T.assertEqual(req.replace_photo_id, '01OLD')
                        T.assertEqual(req.sha256, string.rep('b', 64))
                        return Json.encode({
                            photo_id = '01NEW', name = 'a.jpg', state = 'uploading',
                            upload = { url = 'https://s3.example/new', headers = {} },
                        }), { status = 201 }
                    end
                    return Json.encode({ photo_id = '01NEW', name = 'a.jpg', state = 'processing' }), { status = 200 }
                end,
                put = function() return '', { status = 200 } end,
            }, { sha256File = function() return string.rep('b', 64) end })
            local res, err = client:uploadPhoto('alb1', { name = 'a.jpg', size = 100, path = '/tmp/a.jpg', replace_photo_id = '01OLD' })
            T.assertNil(err)
            T.assertEqual(res.photo_id, '01NEW')
            T.assertEqual(#calls, 3)

            -- 404 on replace_photo_id falls back to upload without replace_photo_id
            local openCalls = 0
            local c2 = makeMockClient({
                request = function(_, _, url, _, body)
                    local req = Json.decode(body)
                    if url:match('/uploads$') then
                        openCalls = openCalls + 1
                        if openCalls == 1 then
                            T.assertEqual(req.replace_photo_id, '01GONE')
                            return '{"error":"not_found"}', { status = 404 }
                        end
                        T.assertNil(req.replace_photo_id)
                        return Json.encode({ photo_id = '01FRESH', name = 'a.jpg', state = 'ready', upload = Json.NULL }), { status = 200 }
                    end
                end,
                put = function() error('unexpected PUT') end,
            })
            local r2, e2 = c2:uploadPhoto('alb1', { name = 'a.jpg', size = 100, path = '/tmp/a.jpg', replace_photo_id = '01GONE' })
            T.assertNil(e2)
            T.assertEqual(r2.photo_id, '01FRESH')
            T.assertEqual(openCalls, 2)
        end,
    },
    {
        name = 'treats empty replace_photo_id as absent',
        fn = function()
            local client = makeMockClient({
                request = function(_, _, _, _, body)
                    local req = Json.decode(body)
                    T.assertNil(req.replace_photo_id)
                    T.assertNil(req.sha256)
                    return Json.encode({ photo_id = '01NEW', name = 'a.jpg', state = 'ready', upload = Json.NULL }), { status = 200 }
                end,
            })
            local res, err = client:uploadPhoto('alb1', { name = 'a.jpg', size = 100, path = '/tmp/a.jpg', replace_photo_id = '' })
            T.assertNil(err)
            T.assertEqual(res.photo_id, '01NEW')
        end,
    },
    {
        name = 'scrubs token from error messages and does not retry requestJson on nil status',
        fn = function()
            local client, calls = makeMockClient({
                request = function() return nil, nil, 'failed using Bearer tok-1.2% on wire' end,
            }, { token = 'tok-1.2%' })
            local res, err = client:createAlbum('Wedding')
            T.assertNil(res)
            T.assertEqual(#calls, 1)
            T.assertNotContains(err.message, 'tok-1.2%')
        end,
    },
    {
        name = 'validates section names and calls section, order, rename, delete endpoints',
        fn = function()
            local ok100 = string.rep('ą', 100)
            T.assertEqual(Api.validateSectionName('  ' .. ok100 .. '  '), ok100)
            for _, bad in ipairs({ '', '   ', '.', '..', 'a/b', 'a\\b', 'a\001b', string.rep('ą', 101) }) do
                local v, verr = Api.validateSectionName(bad)
                T.assertNil(v)
                T.assertNotNil(verr)
            end
            local client, calls = makeMockClient({
                request = function(idx, method, url, _, body)
                    if idx == 1 then T.assertEqual(method, 'GET'); T.assertEqual(url:match('/albums/alb1$'), '/albums/alb1'); return '{"id":"alb1"}', { status = 200 } end
                    if idx == 2 then T.assertEqual(method, 'PATCH'); T.assertEqual(Json.decode(body).title, 'New Title'); return '{"id":"alb1"}', { status = 200 } end
                    if idx == 3 then T.assertEqual(method, 'POST'); T.assertEqual(Json.decode(body).name, 'Vakaras'); return '{"sections":["Vakaras"]}', { status = 201 } end
                    if idx == 4 then T.assertEqual(method, 'PATCH'); T.assertEqual(Json.decode(body).to, 'Rytas'); return '{"sections":["Rytas"]}', { status = 200 } end
                    if idx == 5 then T.assertEqual(method, 'PUT'); T.assertEqual(Json.decode(body).names[1], 'Rytas'); return '{"sections":["Rytas"]}', { status = 200 } end
                    if idx == 6 then T.assertEqual(method, 'PUT'); T.assertEqual(Json.decode(body).photo_ids[1], '01P'); return '{"photo_ids":["01P"]}', { status = 200 } end
                    T.assertEqual(method, 'DELETE'); T.assertEqual(url:match('/photos/01P$'), '/photos/01P'); return '{"deleted":true}', { status = 200 }
                end,
            })
            T.assertEqual(client:getAlbum('alb1').id, 'alb1')
            T.assertEqual(client:renameAlbum('alb1', 'New Title').id, 'alb1')
            T.assertEqual(client:createSection('alb1', 'Vakaras').sections[1], 'Vakaras')
            T.assertEqual(client:renameSection('alb1', 'Vakaras', 'Rytas').sections[1], 'Rytas')
            T.assertEqual(client:reorderSections('alb1', { 'Rytas' }).sections[1], 'Rytas')
            T.assertEqual(client:reorderPhotos('alb1', { '01P' }).photo_ids[1], '01P')
            T.assertEqual(client:deletePhoto('alb1', '01P').deleted, true)
            T.assertEqual(#calls, 7)
        end,
    },
}

return T.runSuite('FtdskApi', tests)
