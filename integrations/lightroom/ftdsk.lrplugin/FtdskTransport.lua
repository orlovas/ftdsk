-- Lightroom Classic SDK transport, secure password storage, and startup version check.
local LrDialogs = import('LrDialogs')
local LrFileUtils = import('LrFileUtils')
local LrHttp = import('LrHttp')
local LrLogger = import('LrLogger')
local LrPasswords = import('LrPasswords')
local LrPrefs = import('LrPrefs')
local LrTasks = import('LrTasks')

local FtdskApi = require('FtdskApi')
local FtdskSha256 = require('FtdskSha256')

local M = { PLUGIN_VERSION = '0.1.0' }
local SALT = 'sk.ftd.lightroom.token.v1'
local logger = LrLogger('ftdsk')
logger:enable('logfile')

local function safeUrl(url) return tostring(url or ''):gsub('%?.*$', '') end
local function tokenKey(serverUrl)
    local norm = FtdskApi.normalizeBaseUrl(serverUrl)
    return norm ~= '' and norm or 'https://ftd.sk/api/v1'
end
function M.storeToken(serverUrl, token) LrPasswords.store(tokenKey(serverUrl), tostring(token or ''), SALT) end
function M.retrieveToken(serverUrl)
    local val = LrPasswords.retrieve(tokenKey(serverUrl), SALT)
    return (type(val) == 'string' and val ~= '') and val or nil
end
function M.sleep(seconds) LrTasks.sleep(seconds) end

function M.fileSize(path)
    local attrs = LrFileUtils.fileAttributes(path)
    if type(attrs) == 'table' and type(attrs.fileSize) == 'number' then return attrs.fileSize end
    local f = io.open(path, 'rb')
    if not f then return 0 end
    local size = f:seek('end') or 0
    f:close()
    return size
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

function M.createTransport()
    return {
        request = function(method, url, headers, body)
            local resp, hdrs
            if method == 'GET' then resp, hdrs = LrHttp.get(url, headers, 60)
            else resp, hdrs = LrHttp.post(url, body or '', headers, method, 60) end
            logger:info(string.format('%s %s -> %s', method, safeUrl(url), tostring(hdrs and hdrs.status or 'network')))
            return resp, hdrs, (not hdrs) and 'Network request failed' or nil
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
            if not nextChunk then return nil, nil, 'Unable to open rendered file' end
            local ok, resp, hdrs = pcall(LrHttp.post, url, nextChunk, putHeaders, 'PUT', 120, size)
            closeFn()
            if not ok then return nil, nil, tostring(resp) end
            logger:info(string.format('PUT %s -> %s', safeUrl(url), tostring(hdrs and hdrs.status or 'network')))
            return resp, hdrs, (not hdrs) and 'Storage upload failed' or nil
        end,
    }
end

function M.makeClient(serverUrl, token, language)
    return FtdskApi.new({
        baseUrl = serverUrl, token = token, language = language or 'en',
        transport = M.createTransport(), sleep = M.sleep, sha256File = M.sha256File,
    })
end

function M.versionNote(pluginInfo)
    local status = FtdskApi.checkPluginVersion(M.PLUGIN_VERSION, pluginInfo)
    if status == 'ok' then return status, nil end
    local dl = type(pluginInfo) == 'table' and type(pluginInfo.download_url) == 'string' and ('\n' .. pluginInfo.download_url) or ''
    if status == 'blocked' then
        return status, 'This ftdsk plugin version (' .. M.PLUGIN_VERSION .. ') is no longer supported. Update required.' .. dl
    end
    return status, 'A newer ftdsk plugin version (' .. tostring(pluginInfo.latest_version) .. ') is available.' .. dl
end

function M.checkStartup()
    LrTasks.startAsyncTask(function()
        local prefs = LrPrefs.prefsForPlugin()
        local url = (type(prefs.serverUrl) == 'string' and prefs.serverUrl ~= '') and prefs.serverUrl or 'https://ftd.sk'
        local token = M.retrieveToken(url)
        if not token then return end
        local me = M.makeClient(url, token, prefs.language):me()
        if not me then return end
        local status, msg = M.versionNote(me.plugin)
        if status ~= 'ok' then LrDialogs.message('ftdsk', msg, status == 'blocked' and 'critical' or 'info') end
    end)
end

return M
