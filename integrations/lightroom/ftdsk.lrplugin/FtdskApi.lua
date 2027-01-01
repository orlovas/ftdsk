-- Pure Lua 5.1 API client, retry loop, and 3-step upload/replace protocol for ftdsk.
local FtdskJson = require('FtdskJson')
local FtdskSha256 = require('FtdskSha256')
local FtdskStrings = require('FtdskStrings')

local M, SECTION_MAX = {}, 100

function M.normalizeBaseUrl(url)
    local s = tostring(url or ''):match('^%s*(.-)%s*$'):gsub('/+$', '')
    if s == '' then return '' end
    local scheme, rest = s:match('^([A-Za-z][A-Za-z0-9+.-]*)://(.+)$')
    if scheme then
        local authority, path = rest:match('^([^/]*)(.*)$')
        s = scheme:lower() .. '://' .. authority:lower() .. path
    end
    if s:sub(-7) == '/api/v1' then return s end
    return s .. '/api/v1'
end

function M.validateServerUrl(url, language)
    local t = FtdskStrings.translator(language)
    local s = tostring(url or ''):match('^%s*(.-)%s*$')
    if s == '' or s:find('[%z\001-\031\127%s\\?#]') then
        return nil, t('invalid_server_url')
    end
    local scheme, rest = s:match('^([A-Za-z][A-Za-z0-9+.-]*)://(.+)$')
    if not scheme then return nil, t('invalid_server_url') end
    scheme = scheme:lower()
    if scheme ~= 'https' and scheme ~= 'http' then
        return nil, t('invalid_server_url')
    end
    local authority = rest:match('^([^/]+)')
    if not authority or authority:find('@', 1, true) then
        return nil, t('invalid_server_url')
    end
    local host, portStr
    if authority:sub(1, 1) == '[' then
        local portRest
        host, portRest = authority:match('^%[([0-9A-Fa-f:]+)%](.*)$')
        if not host then return nil, t('invalid_server_url') end
        local _, colons = host:gsub(':', '')
        local _, doubleColons = host:gsub('::', '')
        if colons < 2 or doubleColons > 1 or host:find(':::', 1, true) then
            return nil, t('invalid_server_url')
        end
        if portRest ~= '' then
            portStr = portRest:match('^:(%d+)$')
            if not portStr then return nil, t('invalid_server_url') end
        end
    else
        local colon = authority:find(':', 1, true)
        if colon then
            host = authority:sub(1, colon - 1)
            portStr = authority:sub(colon + 1)
            if not portStr:match('^%d+$') then return nil, t('invalid_server_url') end
        else
            host = authority
        end
        if host == '' or not host:match('^[A-Za-z0-9.-]+$')
            or host:sub(1, 1) == '.' or host:sub(-1) == '.'
            or host:sub(1, 1) == '-' or host:sub(-1) == '-'
            or host:find('..', 1, true) then
            return nil, t('invalid_server_url')
        end
    end
    if portStr then
        local port = tonumber(portStr)
        if not port or port < 1 or port > 65535 then return nil, t('invalid_server_url') end
    end
    if scheme == 'http' and host:lower() ~= 'localhost' and host:lower() ~= '127.0.0.1' then
        return nil, t('invalid_server_url')
    end
    return s
end

function M.validateSectionName(name, language)
    local t = FtdskStrings.translator(language)
    local s = tostring(name or ''):match('^%s*(.-)%s*$')
    if s == '' or s == '.' or s == '..' or s:find('[%z\001-\031\127/\\]') then
        return nil, t('section_invalid')
    end
    local _, chars = s:gsub('[^\128-\191]', '')
    if chars > SECTION_MAX then return nil, t('section_too_long', SECTION_MAX) end
    return s
end

-- "album" for a gallery, "album/section" for a collection inside a set.
function M.parseRemoteId(remoteId)
    if type(remoteId) ~= 'string' or remoteId == '' then return nil, nil end
    local alb, sec = remoteId:match('^([^/]+)/(.+)$')
    if alb then return alb, sec end
    return remoteId, nil
end

local function parseVersion(v)
    local a, b, c = tostring(v or ''):match('^(%d+)%.(%d+)%.(%d+)')
    if not a then return nil end
    return { tonumber(a), tonumber(b), tonumber(c) }
end

function M.compareVersion(a, b)
    local pa, pb = parseVersion(a), parseVersion(b)
    if not pa or not pb then return 0 end
    for i = 1, 3 do
        if pa[i] < pb[i] then return -1 end
        if pa[i] > pb[i] then return 1 end
    end
    return 0
end

function M.checkPluginVersion(current, pluginInfo)
    if type(pluginInfo) ~= 'table' then return 'ok' end
    if pluginInfo.minimum_version and M.compareVersion(current, pluginInfo.minimum_version) < 0 then
        return 'blocked'
    end
    if pluginInfo.latest_version and M.compareVersion(current, pluginInfo.latest_version) < 0 then
        return 'update_available'
    end
    return 'ok'
end

local function findHeader(headers, name)
    if type(headers) ~= 'table' then return nil end
    local target = name:lower()
    for _, h in ipairs(headers) do
        if type(h) == 'table' and type(h.field) == 'string' and h.field:lower() == target then
            return h.value
        end
    end
    for k, v in pairs(headers) do
        if type(k) == 'string' and k:lower() == target then return v end
    end
    return nil
end

local function retryDelay(headers, attempt)
    local ra = tonumber(findHeader(headers, 'retry-after'))
    if ra and ra > 0 then
        if ra < 1 then return 1 end
        if ra > 120 then return 120 end
        return ra
    end
    return math.pow and math.pow(2, attempt - 1) or (2 ^ (attempt - 1))
end

local function scrubToken(msg, token)
    if type(msg) ~= 'string' or token == '' then return msg end
    local out, pos, tlen = {}, 1, #token
    while true do
        local s, e = msg:find(token, pos, true)
        if not s then
            out[#out + 1] = msg:sub(pos)
            return table.concat(out)
        end
        out[#out + 1] = msg:sub(pos, s - 1)
        out[#out + 1] = '[REDACTED]'
        pos = e + 1
    end
end

local function makeError(status, data, fallback, token)
    local errCode = type(data) == 'table' and data.error or nil
    local msg = type(data) == 'table' and data.message or fallback or ('HTTP ' .. tostring(status or 'network'))
    return { status = status, error = errCode, message = scrubToken(msg, token or ''), fields = type(data) == 'table' and data.fields or nil }
end

function M.new(opts)
    assert(type(opts) == 'table' and opts.transport, 'transport is required')
    local validUrl, urlErr = M.validateServerUrl(opts.baseUrl, opts.language)
    assert(validUrl, urlErr)
    local baseUrl = M.normalizeBaseUrl(validUrl)
    local token = tostring(opts.token or '')
    local lang = opts.language or 'en'
    local t, transport = FtdskStrings.translator(lang), opts.transport
    local sleep = opts.sleep or function() end
    local sha256File = opts.sha256File or FtdskSha256.file
    local maxRetries = opts.maxRetries or 3
    local maxUploadCycles = opts.maxUploadCycles or 3

    local client = {}

    local function requestJson(method, path, payload)
        local headers = {
            { field = 'Authorization', value = 'Bearer ' .. token },
            { field = 'Accept', value = 'application/json' },
            { field = 'Accept-Language', value = lang },
        }
        local body = nil
        if payload ~= nil then
            body = FtdskJson.encode(payload)
            headers[#headers + 1] = { field = 'Content-Type', value = 'application/json' }
        end
        for attempt = 1, maxRetries + 1 do
            local respBody, respHdrs, transportErr = transport.request(method, baseUrl .. path, headers, body)
            local status = type(respHdrs) == 'table' and respHdrs.status or nil
            if status and status >= 200 and status < 300 then
                local decoded = FtdskJson.decode(respBody or '{}')
                if not decoded then return nil, makeError(status, nil, t('bad_response', status), token) end
                return decoded
            end
            local retryable = status == 429 or (status ~= nil and status >= 500 and status < 600)
            if retryable and attempt <= maxRetries then
                sleep(retryDelay(respHdrs, attempt))
            else
                local parsed = type(respBody) == 'string' and respBody ~= '' and select(1, FtdskJson.decode(respBody)) or nil
                return nil, makeError(status, parsed, transportErr, token)
            end
        end
    end

    function client:me() return requestJson('GET', '/me') end
    function client:listAlbums() return requestJson('GET', '/albums') end
    function client:createAlbum(title) return requestJson('POST', '/albums', { title = title }) end
    function client:getAlbum(albumId) return requestJson('GET', '/albums/' .. albumId) end
    function client:renameAlbum(albumId, title) return requestJson('PATCH', '/albums/' .. albumId, { title = title }) end
    function client:createSection(albumId, name) return requestJson('POST', '/albums/' .. albumId .. '/sections', { name = name }) end
    function client:renameSection(albumId, fromName, toName)
        return requestJson('PATCH', '/albums/' .. albumId .. '/sections', { from = fromName, to = toName })
    end
    function client:reorderSections(albumId, names) return requestJson('PUT', '/albums/' .. albumId .. '/sections/order', { names = names }) end
    function client:reorderPhotos(albumId, photoIds) return requestJson('PUT', '/albums/' .. albumId .. '/order', { photo_ids = photoIds }) end
    function client:deletePhoto(albumId, photoId) return requestJson('DELETE', '/albums/' .. albumId .. '/photos/' .. photoId) end
    function client:selections(albumId) return requestJson('GET', '/albums/' .. albumId .. '/selections') end

    function client:uploadPhoto(albumId, photoOpts)
        local replaceId = photoOpts.replace_photo_id
        if replaceId == '' then replaceId = nil end
        local cachedSha = nil
        local function getSha256()
            if cachedSha then return cachedSha end
            local h, err = sha256File(photoOpts.path)
            if not h then return nil, makeError(nil, nil, tostring(err), token) end
            cachedSha = h
            return h
        end
        local lastErr = nil
        for cycle = 1, maxUploadCycles do
            local openBody = { name = photoOpts.name, size = photoOpts.size }
            if replaceId then
                local sha, shaErr = getSha256()
                if not sha then return nil, shaErr end
                openBody.replace_photo_id = replaceId
                openBody.sha256 = sha
            end
            local step1, err1 = requestJson('POST', '/albums/' .. albumId .. '/uploads', openBody)
            if not step1 and err1 and err1.status == 404 and replaceId then
                replaceId = nil
                openBody = { name = photoOpts.name, size = photoOpts.size }
                step1, err1 = requestJson('POST', '/albums/' .. albumId .. '/uploads', openBody)
            end
            if not step1 then return nil, err1 end
            local photoId, finalName = step1.photo_id, step1.name or photoOpts.name
            if step1.upload == nil then
                return { photo_id = photoId, name = finalName, state = step1.state, uploaded = false }
            end
            local putHeaders = {}
            if type(step1.upload.headers) == 'table' then
                for k, v in pairs(step1.upload.headers) do
                    if type(k) == 'string' and k:lower() ~= 'authorization' then
                        putHeaders[#putHeaders + 1] = { field = k, value = tostring(v) }
                    end
                end
            end
            local _, putHdrs, putErr = transport.putFile(step1.upload.url, putHeaders, photoOpts.path, photoOpts.size)
            local putStatus = type(putHdrs) == 'table' and putHdrs.status or nil
            if putStatus and ((putStatus >= 200 and putStatus < 300) or putStatus == 412) then
                local completeBody = {}
                if putStatus == 412 then
                    local sha, shaErr = getSha256()
                    if not sha then return nil, shaErr end
                    completeBody.sha256 = sha
                end
                local step3, err3 = requestJson('POST', '/albums/' .. albumId .. '/uploads/' .. photoId .. '/complete', completeBody)
                if step3 then
                    return { photo_id = step3.photo_id or photoId, name = step3.name or finalName, state = step3.state, uploaded = true }
                end
                local restart = err3 and ((err3.status == 409 and err3.error == 'checksum_mismatch')
                    or (err3.status == 422 and err3.error == 'upload_failed'))
                if not restart or cycle == maxUploadCycles then return nil, err3 end
                lastErr = err3
            elseif (putStatus == nil or putStatus == 429 or (putStatus >= 500 and putStatus < 600)) and cycle < maxUploadCycles then
                sleep(retryDelay(putHdrs, cycle))
                lastErr = makeError(putStatus, nil, putErr, token)
            else
                return nil, makeError(putStatus, nil, putErr, token)
            end
        end
        return nil, lastErr
    end

    return client
end

return M
