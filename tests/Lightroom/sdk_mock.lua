-- Mocked Lightroom Classic SDK environment for unit tests.
local M = {}

function M.setup(opts)
    opts = opts or {}
    package.loaded.FtdskTransport = nil
    package.loaded.FtdskServiceProvider = nil
    package.loaded.FtdskInit = nil

    local state = {
        passwords = opts.passwords or {},
        prefs = opts.prefs or {},
        logs = {},
        dialogs = {},
        deleted = {},
        httpCalls = {},
        sleeps = {},
        files = opts.files or {},
        collectionsByLocalId = opts.collectionsByLocalId or {},
        writeAccessCalls = 0,
    }

    local modules = {
        LrApplication = {
            activeCatalog = function()
                return {
                    withWriteAccessDo = function(_, _, fn)
                        state.writeAccessCalls = state.writeAccessCalls + 1
                        fn()
                    end,
                    getPublishedCollectionByLocalIdentifier = function(_, id)
                        return state.collectionsByLocalId[id]
                    end,
                }
            end,
        },
        LrLogger = function()
            return {
                enable = function() end,
                info = function(_, msg) state.logs[#state.logs + 1] = msg end,
                warn = function(_, msg) state.logs[#state.logs + 1] = msg end,
            }
        end,
        LrPasswords = {
            store = function(k, v, salt) state.passwords[k .. '|' .. tostring(salt)] = v end,
            retrieve = function(k, salt) return state.passwords[k .. '|' .. tostring(salt)] end,
        },
        LrPrefs = { prefsForPlugin = function() return state.prefs end },
        LrDialogs = {
            message = function(title, msg, style)
                state.dialogs[#state.dialogs + 1] = { title = title, message = msg, style = style }
            end,
        },
        LrErrors = { throwUserError = function(msg) error('USER_ERROR:' .. tostring(msg), 2) end },
        LrTasks = {
            sleep = function(sec) state.sleeps[#state.sleeps + 1] = sec end,
            yield = function() end,
            startAsyncTask = function(fn) fn() end,
        },
        LrFileUtils = {
            fileAttributes = function(path)
                if state.files[path] then return { fileSize = #state.files[path] } end
                return nil
            end,
            readFile = function(path) return state.files[path] end,
            delete = function(path) state.deleted[#state.deleted + 1] = path end,
        },
        LrHttp = {
            get = function(url, headers)
                state.httpCalls[#state.httpCalls + 1] = { method = 'GET', url = url, headers = headers }
                return opts.onRequest('GET', url, headers, nil)
            end,
            post = function(url, bodyOrFn, headers, method, _, totalSize)
                local body = bodyOrFn
                if type(bodyOrFn) == 'function' then
                    local chunks = {}
                    while true do
                        local c = bodyOrFn()
                        if not c then break end
                        chunks[#chunks + 1] = c
                    end
                    body = table.concat(chunks)
                end
                state.httpCalls[#state.httpCalls + 1] = { method = method or 'POST', url = url, headers = headers, body = body, totalSize = totalSize }
                return opts.onRequest(method or 'POST', url, headers, body, totalSize)
            end,
        },
        LrView = {
            bind = function(k) return { bind = k } end,
            share = function(k) return { share = k } end,
        },
    }
    if opts.withDigest then
        modules.LrDigest = {
            SHA256 = {
                init = function()
                    local buf = {}
                    return {
                        update = function(_, c) buf[#buf + 1] = c end,
                        digest = function() return opts.digestHex or string.rep('c', 64) end,
                    }
                end,
                digest = function() return opts.digestHex or string.rep('c', 64) end,
            },
        }
    end

    _G.import = function(name)
        if not modules[name] then error('Module not mocked: ' .. tostring(name)) end
        return modules[name]
    end
    return state
end

return M
