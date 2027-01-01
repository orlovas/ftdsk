-- Lightroom Classic SDK transport, secure password storage, and startup version check.
local LrDialogs, LrErrors, LrFileUtils, LrHttp, LrLogger, LrPasswords, LrPrefs, LrTasks =
    import('LrDialogs'), import('LrErrors'), import('LrFileUtils'), import('LrHttp'), import('LrLogger'), import('LrPasswords'), import('LrPrefs'), import('LrTasks')
local FtdskApi, FtdskSha256, FtdskStrings = require('FtdskApi'), require('FtdskSha256'), require('FtdskStrings')
local M, SALT = { PLUGIN_VERSION = '0.1.4' }, 'sk.ftd.lightroom.token.v1'
local logger = LrLogger('ftdsk')
logger:enable('logfile')

local function safeUrl(url) return tostring(url or ''):gsub('%?.*$', '') end
function M.resolveUrl(serverUrl)
    local norm = FtdskApi.normalizeBaseUrl(serverUrl)
    return norm ~= '' and tostring(serverUrl):match('^%s*(.-)%s*$') or 'https://ftdsk.com'
end
function M.tokenKey(serverUrl) return FtdskApi.normalizeBaseUrl(M.resolveUrl(serverUrl)) end
function M.validatedUrl(serverUrl, language)
    return FtdskApi.validateServerUrl(M.resolveUrl(serverUrl), language)
end
function M.storeToken(serverUrl, token)
    local url = M.validatedUrl(serverUrl)
    if not url then return false end
    local t = tostring(token or '')
    if t == '' and not M.retrieveToken(url) then return true end
    LrPasswords.store(M.tokenKey(url), t, SALT)
    return true
end
local function httpError(hdrs, fallback)
    if type(hdrs) == 'table' and hdrs.status then return nil end
    local e = type(hdrs) == 'table' and type(hdrs.error) == 'table' and (hdrs.error.name or hdrs.error.errorCode) or nil
    return e and tostring(e) or fallback
end
function M.retrieveToken(serverUrl)
    local url = M.validatedUrl(serverUrl)
    if not url then return nil end
    local val = LrPasswords.retrieve(M.tokenKey(url), SALT)
    return (type(val) == 'string' and val ~= '') and val or nil
end
function M.sleep(seconds) LrTasks.sleep(seconds) end

function M.fileSize(path)
    local attrs = LrFileUtils.fileAttributes(path)
    if type(attrs) == 'table' and type(attrs.fileSize) == 'number' then return attrs.fileSize end
    local f = io.open(path, 'rb')
    if not f then return 0 end
    local size = f:seek('end') or 0; f:close(); return size
end

local function openReader(path)
    local f = io.open(path, 'rb')
    if f then
        return function()
            local c, rerr = f:read(65536)
            if not c and rerr then error(rerr) end
            return c
        end, function() f:close() end
    end
    local bytes = LrFileUtils.readFile(path)
    if type(bytes) ~= 'string' then return nil end
    local offset = 1
    return function()
        if offset > #bytes then return nil end
        local slice = bytes:sub(offset, offset + 65535); offset = offset + 65536
        return slice
    end, function() end
end

function M.sha256File(path)
    local okDigest, LrDigest = pcall(import, 'LrDigest')
    local nextChunk, closeFn = openReader(path)
    if not nextChunk then return nil, 'Unable to read file for hashing' end
    local useDigest = okDigest and LrDigest and LrDigest.SHA256 and LrDigest.SHA256.init
    local hasher = useDigest and LrDigest.SHA256.init() or FtdskSha256.new()
    local ok, res = pcall(function()
        while true do
            local c = nextChunk()
            if not c then break end
            hasher:update(c); LrTasks.yield()
        end
        return useDigest and tostring(hasher:digest()):lower() or hasher:finish()
    end)
    closeFn()
    if ok and #res == 64 then return res end
    return nil, tostring(res)
end

function M.createTransport(language)
    local t = FtdskStrings.translator(language)
    return {
        request = function(method, url, headers, body)
            local resp, hdrs
            if method == 'GET' then resp, hdrs = LrHttp.get(url, headers, 60)
            else resp, hdrs = LrHttp.post(url, body or '', headers, method, 60) end
            logger:info(string.format('%s %s -> %s', method, safeUrl(url), tostring(hdrs and hdrs.status or 'network')))
            return resp, hdrs, httpError(hdrs, t('network_failed'))
        end,
        putFile = function(url, headers, path, size)
            local putHeaders, hasCt = {}, false
            for _, h in ipairs(headers or {}) do
                if h.field and h.field:lower() ~= 'authorization' then
                    if h.field:lower() == 'content-type' then hasCt = true end
                    putHeaders[#putHeaders + 1] = h
                end
            end
            if not hasCt then putHeaders[#putHeaders + 1] = { field = 'Content-Type', value = 'skip' } end
            local nextChunk, closeFn = openReader(path)
            if not nextChunk then return nil, nil, t('open_failed') end
            local ok, resp, hdrs = pcall(LrHttp.post, url, nextChunk, putHeaders, 'PUT', 120, size)
            closeFn()
            if not ok then return nil, nil, tostring(resp) end
            logger:info(string.format('PUT %s -> %s', safeUrl(url), tostring(hdrs and hdrs.status or 'network')))
            return resp, hdrs, httpError(hdrs, t('storage_failed'))
        end,
    }
end

function M.makeClient(serverUrl, token, language)
    return FtdskApi.new({ baseUrl = M.resolveUrl(serverUrl), token = token, language = language or 'en',
        transport = M.createTransport(language), sleep = M.sleep, sha256File = M.sha256File })
end

function M.clientFromSettings(settings, mustThrow)
    local s = settings or {}
    local url, urlErr = M.validatedUrl(s.serverUrl, s.language)
    if not url then
        if mustThrow then LrErrors.throwUserError(urlErr) end
        return nil
    end
    local key = M.tokenKey(url)
    local inline = (type(s._token) == 'string' and s._token ~= '' and (s._tokenUrl == nil or s._tokenUrl == key)) and s._token or nil
    local tok = inline or M.retrieveToken(url)
    if not tok then
        if mustThrow then LrErrors.throwUserError(FtdskStrings.of(s)('missing_token')) end
        return nil
    end
    return M.makeClient(url, tok, s.language), url
end

function M.versionNote(pluginInfo, language)
    local status = FtdskApi.checkPluginVersion(M.PLUGIN_VERSION, pluginInfo)
    if status == 'ok' then return status, nil end
    local dl = type(pluginInfo) == 'table' and type(pluginInfo.download_url) == 'string' and ('\n' .. pluginInfo.download_url) or ''
    local t = FtdskStrings.translator(language)
    if status == 'blocked' then return status, t('version_blocked', M.PLUGIN_VERSION, dl) end
    return status, t('version_available', tostring(pluginInfo.latest_version), dl)
end

function M.checkStartup()
    LrTasks.startAsyncTask(function()
        local prefs = LrPrefs.prefsForPlugin()
        local url = M.validatedUrl(prefs.serverUrl, prefs.language)
        if not url then return end
        local token = M.retrieveToken(url)
        local me = token and M.makeClient(url, token, prefs.language):me() or nil
        if not me then return end
        local status, msg = M.versionNote(me.plugin, prefs.language)
        if status ~= 'ok' then LrDialogs.message('ftdsk', msg, status == 'blocked' and 'critical' or 'info') end
    end)
end

return M
