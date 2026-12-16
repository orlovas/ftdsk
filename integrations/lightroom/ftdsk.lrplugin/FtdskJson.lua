-- Pure Lua 5.1 JSON encoder/decoder (RFC 8259) for the ftdsk Lightroom plugin.
local M = {}

M.NULL = {}

local ESCAPES = {
    ['\\'] = '\\\\', ['"'] = '\\"', ['\b'] = '\\b',
    ['\f'] = '\\f', ['\n'] = '\\n', ['\r'] = '\\r', ['\t'] = '\\t',
}

local function encodeString(s)
    local out = s:gsub('[\\"%z\001-\031]', function(ch)
        return ESCAPES[ch] or string.format('\\u%04x', string.byte(ch))
    end)
    return '"' .. out .. '"'
end

local function isArray(tbl)
    local max, count = 0, 0
    for k in pairs(tbl) do
        if type(k) ~= 'number' or k < 1 or math.floor(k) ~= k then
            return false, 0
        end
        if k > max then max = k end
        count = count + 1
    end
    return count > 0 and max == count, max
end

local function encodeValue(val, seen)
    if val == nil or val == M.NULL then return 'null' end
    local t = type(val)
    if t == 'boolean' then return val and 'true' or 'false' end
    if t == 'number' then
        if val ~= val or val == math.huge or val == -math.huge then error('Cannot encode non-finite number to JSON') end
        if math.floor(val) == val and math.abs(val) < 4503599627370496 then return string.format('%.0f', val) end
        return string.format('%.17g', val)
    end
    if t == 'string' then return encodeString(val) end
    if t ~= 'table' then error('Cannot encode type ' .. t .. ' to JSON') end
    if seen[val] then error('Circular table reference in JSON') end
    seen[val] = true
    local arr, len = isArray(val)
    local parts = {}
    if arr then
        for i = 1, len do parts[i] = encodeValue(val[i], seen) end
        seen[val] = nil
        return '[' .. table.concat(parts, ',') .. ']'
    end
    local keys = {}
    for k in pairs(val) do
        if type(k) ~= 'string' then error('JSON object keys must be strings') end
        keys[#keys + 1] = k
    end
    table.sort(keys)
    for i = 1, #keys do
        local k = keys[i]
        parts[i] = encodeString(k) .. ':' .. encodeValue(val[k], seen)
    end
    seen[val] = nil
    return '{' .. table.concat(parts, ',') .. '}'
end

function M.encode(value) return encodeValue(value, {}) end

local function codepointToUtf8(cp)
    if cp < 128 then return string.char(cp) end
    if cp < 2048 then return string.char(192 + math.floor(cp / 64), 128 + (cp % 64)) end
    if cp < 65536 then
        return string.char(224 + math.floor(cp / 4096), 128 + (math.floor(cp / 64) % 64), 128 + (cp % 64))
    end
    return string.char(240 + math.floor(cp / 262144), 128 + (math.floor(cp / 4096) % 64),
        128 + (math.floor(cp / 64) % 64), 128 + (cp % 64))
end

local UNESCAPE = { ['"'] = '"', ['\\'] = '\\', ['/'] = '/', b = '\b', f = '\f', n = '\n', r = '\r', t = '\t' }

function M.decode(str)
    if type(str) ~= 'string' then return nil, 'Expected JSON string' end
    local len, pos = #str, 1
    local function skipWs()
        local _, e = str:find('^[ \t\r\n]*', pos)
        pos = (e or pos - 1) + 1
    end
    local function parseString()
        pos = pos + 1
        local chunks = {}
        while pos <= len do
            local ch = str:sub(pos, pos)
            if ch == '"' then pos = pos + 1; return table.concat(chunks) end
            if string.byte(ch) < 32 then error('Unescaped control char at ' .. pos) end
            if ch == '\\' then
                local esc = str:sub(pos + 1, pos + 1)
                if UNESCAPE[esc] then
                    chunks[#chunks + 1] = UNESCAPE[esc]
                    pos = pos + 2
                elseif esc == 'u' then
                    local hex = str:sub(pos + 2, pos + 5)
                    local cp = hex:match('^%x%x%x%x$') and tonumber(hex, 16)
                    if not cp then error('Invalid unicode escape at ' .. pos) end
                    pos = pos + 6
                    if cp >= 0xD800 and cp <= 0xDBFF and str:sub(pos, pos + 1) == '\\u' then
                        local hex2 = str:sub(pos + 2, pos + 5)
                        local low = hex2:match('^%x%x%x%x$') and tonumber(hex2, 16)
                        if low and low >= 0xDC00 and low <= 0xDFFF then
                            cp = 0x10000 + (cp - 0xD800) * 1024 + (low - 0xDC00)
                            pos = pos + 6
                        end
                    end
                    chunks[#chunks + 1] = codepointToUtf8(cp)
                else
                    error('Invalid escape at ' .. pos)
                end
            else
                local _, nextStop = str:find('^[^\\"%z\001-\031]+', pos)
                chunks[#chunks + 1] = str:sub(pos, nextStop)
                pos = nextStop + 1
            end
        end
        error('Unterminated JSON string')
    end
    local parseValue
    local function parseContainer(closeChar, isObj)
        pos = pos + 1
        skipWs()
        local out = {}
        if str:sub(pos, pos) == closeChar then pos = pos + 1; return out end
        while true do
            if isObj then
                skipWs()
                if str:sub(pos, pos) ~= '"' then error('Expected object key at ' .. pos) end
                local k = parseString()
                skipWs()
                if str:sub(pos, pos) ~= ':' then error('Expected : at ' .. pos) end
                pos = pos + 1
                local v = parseValue()
                if v ~= M.NULL then out[k] = v end
            else
                out[#out + 1] = parseValue()
            end
            skipWs()
            local sep = str:sub(pos, pos)
            if sep == closeChar then pos = pos + 1; return out end
            if sep ~= ',' then error('Expected , or ' .. closeChar .. ' at ' .. pos) end
            pos = pos + 1
        end
    end
    parseValue = function()
        skipWs()
        local ch = str:sub(pos, pos)
        if ch == '"' then return parseString() end
        if ch == '{' then return parseContainer('}', true) end
        if ch == '[' then return parseContainer(']', false) end
        if str:sub(pos, pos + 3) == 'true' then pos = pos + 4; return true end
        if str:sub(pos, pos + 4) == 'false' then pos = pos + 5; return false end
        if str:sub(pos, pos + 3) == 'null' then pos = pos + 4; return M.NULL end
        local numStr = str:match('^-?%d+%.?%d*[eE]?[+-]?%d*', pos)
        if numStr and numStr:match('^-?%d') and not numStr:match('[%.eE+-]$') then
            local valid = str:match('^-?%d+%.%d+[eE][+-]?%d+', pos)
                or str:match('^-?%d+[eE][+-]?%d+', pos)
                or str:match('^-?%d+%.%d+', pos)
                or str:match('^-?%d+', pos)
            if valid == numStr and not (valid:match('^-?0%d')) then
                pos = pos + #valid
                return tonumber(valid)
            end
        end
        error('Unexpected token at ' .. pos)
    end
    local ok, res = pcall(function()
        local v = parseValue()
        skipWs()
        if pos <= len then error('Trailing characters at ' .. pos) end
        return v
    end)
    if not ok then return nil, res end
    return res
end

return M
