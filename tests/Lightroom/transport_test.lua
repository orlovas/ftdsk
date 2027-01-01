local T = require('test_helper')
local Mock = require('sdk_mock')
local Json = require('FtdskJson')

local function headerValue(headers, name)
    local target = name:lower()
    for _, h in ipairs(headers or {}) do
        if h.field and h.field:lower() == target then return h.value end
    end
    return nil
end

local tests = {
    {
        name = 'stores and retrieves token via LrPasswords normalized by server url without storing empty keys',
        fn = function()
            local state = Mock.setup()
            local Transport = require('FtdskTransport')
            T.assertNil(Transport.retrieveToken('https://ftd.sk'))
            Transport.storeToken('https://ftd.sk', '')
            T.assertNil(next(state.passwords))
            Transport.storeToken('https://ftd.sk/', 'secret-tok-1')
            T.assertEqual(Transport.retrieveToken('https://ftd.sk/api/v1'), 'secret-tok-1')
            Transport.storeToken('https://ftd.sk', '')
            T.assertNil(Transport.retrieveToken('https://ftd.sk'))
            T.assertEqual(Transport.resolveUrl('   '), 'https://ftdsk.com')
        end,
    },
    {
        name = 'PUT strips Authorization, sets Content-Type skip, streams body, and never logs token or query',
        fn = function()
            local tmp = os.tmpname()
            local f = assert(io.open(tmp, 'wb'))
            f:write('hello-jpeg-bytes')
            f:close()
            local state = Mock.setup({
                onRequest = function() return '', { status = 200 } end,
            })
            local ok, err = pcall(function()
                local Transport = require('FtdskTransport')
                local tr = Transport.createTransport()
                local _, hdrs = tr.putFile(
                    'https://s3.example/bucket/obj?X-Amz-Signature=supersecret',
                    { { field = 'Authorization', value = 'Bearer secret-tok-1' }, { field = 'If-None-Match', value = '*' } },
                    tmp,
                    16
                )
                T.assertEqual(hdrs.status, 200)
                local call = state.httpCalls[1]
                T.assertEqual(call.method, 'PUT')
                T.assertEqual(call.body, 'hello-jpeg-bytes')
                T.assertEqual(call.totalSize, 16)
                T.assertNil(headerValue(call.headers, 'Authorization'))
                T.assertEqual(headerValue(call.headers, 'If-None-Match'), '*')
                T.assertEqual(headerValue(call.headers, 'Content-Type'), 'skip')
                for _, line in ipairs(state.logs) do
                    T.assertNotContains(line, 'secret-tok-1')
                    T.assertNotContains(line, 'X-Amz-Signature')
                end
            end)
            os.remove(tmp)
            if not ok then error(err) end
        end,
    },
    {
        name = 'sha256File supports LrDigest when present and FtdskSha256 fallback otherwise',
        fn = function()
            Mock.setup({ withDigest = true, digestHex = string.rep('D', 64), files = { ['mem://a.jpg'] = 'abc' } })
            local Tr1 = require('FtdskTransport')
            T.assertEqual(Tr1.sha256File('mem://a.jpg'), string.rep('d', 64))

            Mock.setup({ withDigest = false, files = { ['mem://a.jpg'] = 'abc' } })
            local Tr2 = require('FtdskTransport')
            T.assertEqual(Tr2.sha256File('mem://a.jpg'), 'ba7816bf8f01cfea414140de5dae2223b00361a396177a9cb410ff61f20015ad')
        end,
    },
    {
        name = 'startup check calls GET /me and notifies when update required or available',
        fn = function()
            local state = Mock.setup({
                prefs = { serverUrl = 'http://localhost:8000' },
                onRequest = function(_, url)
                    T.assertEqual(url, 'http://localhost:8000/api/v1/me')
                    return Json.encode({
                        account = { email = 'jonas@example.com' },
                        plus_active = true,
                        file_limit_bytes = 26214400,
                        plugin = { minimum_version = '0.2.0', latest_version = '0.3.0', download_url = 'https://ftd.sk/dl' },
                    }), { status = 200 }
                end,
            })
            local Transport = require('FtdskTransport')
            Transport.storeToken('http://localhost:8000', 'tok-startup')
            require('FtdskInit')
            T.assertEqual(#state.httpCalls, 1)
            T.assertEqual(#state.dialogs, 1)
            T.assertEqual(state.dialogs[1].style, 'critical')
            T.assertNotContains(table.concat(state.logs, '\n'), 'tok-startup')
            local info = assert(loadfile('integrations/lightroom/ftdsk.lrplugin/Info.lua'))()
            T.assertEqual(info.LrForceInitPlugin, true)
        end,
    },
    {
        name = 'extracts LrHttp hdrs.error.name on network failure without status',
        fn = function()
            Mock.setup({
                onRequest = function() return nil, { error = { errorCode = 'cannotConnectToHost', name = 'Could not connect to server' } } end,
            })
            local Transport = require('FtdskTransport')
            local tr = Transport.createTransport()
            local resp, hdrs, err = tr.request('GET', 'https://ftd.sk/api/v1/me', {})
            T.assertNil(resp)
            T.assertNotNil(hdrs)
            T.assertEqual(err, 'Could not connect to server')
        end,
    },
    {
        name = 'refuses invalid server urls in token storage, clientFromSettings, and checkStartup',
        fn = function()
            local state = Mock.setup({
                passwords = { ['http://evil.com/api/v1|sk.ftd.lightroom.token.v1'] = 'raw-secret' },
                prefs = { serverUrl = 'http://evil.com', language = 'en' },
                onRequest = function() error('must not send HTTP') end,
            })
            local Transport = require('FtdskTransport')
            T.assertEqual(Transport.storeToken('http://evil.com', 'tok-bad'), false)
            T.assertEqual(state.passwords['http://evil.com/api/v1|sk.ftd.lightroom.token.v1'], 'raw-secret')
            T.assertNil(Transport.retrieveToken('http://evil.com'))
            T.assertEqual(Transport.storeToken('http://127.0.0.1:8000', 'tok-local'), true)
            T.assertEqual(Transport.retrieveToken('http://127.0.0.1:8000/api/v1/'), 'tok-local')

            local okEn, errEn = pcall(Transport.clientFromSettings, { serverUrl = 'http://ftdsk.com', language = 'en' }, true)
            T.assertEqual(okEn, false)
            T.assertNotNil(tostring(errEn):find('USER_ERROR:', 1, true))
            T.assertNotNil(tostring(errEn):find('https://', 1, true))

            local okLt, errLt = pcall(Transport.clientFromSettings, { serverUrl = 'http://ftdsk.com', language = 'lt' }, true)
            T.assertEqual(okLt, false)
            T.assertNotNil(tostring(errLt):find('USER_ERROR:', 1, true))
            T.assertNotNil(tostring(errLt):find('https://', 1, true))
            T.assertNotNil(tostring(errLt):find('leidžiamas', 1, true))

            T.assertNil(Transport.clientFromSettings({ serverUrl = 'http://ftdsk.com', language = 'en' }, false))

            local okStale, errStale = pcall(Transport.clientFromSettings, {
                serverUrl = 'https://new.example',
                _token = 'tok-old',
                _tokenUrl = 'https://old.example/api/v1',
                language = 'en',
            }, true)
            T.assertEqual(okStale, false)
            T.assertNotNil(tostring(errStale):find('Missing ftdsk API token', 1, true))

            Transport.checkStartup()
            T.assertEqual(#state.httpCalls, 0)
            T.assertEqual(#state.dialogs, 0)
        end,
    },
}

return T.runSuite('FtdskTransport', tests)
