-- Pure Lua 5.1 streaming SHA-256 (FIPS 180-4) without bit-library dependencies.
local M = {}

local floor = math.floor
local MOD = 4294967296
local function buildPureOps()
    local XOR8, POW2 = {}, { [0] = 1 }
    for i = 1, 32 do POW2[i] = POW2[i - 1] * 2 end
    for i = 0, 255 do
        for j = 0, 255 do
            local a, b, r, p = i, j, 0, 1
            while a > 0 or b > 0 do
                if (a % 2) ~= (b % 2) then r = r + p end
                a, b, p = floor(a / 2), floor(b / 2), p * 2
            end
            XOR8[i * 256 + j] = r
        end
    end
    local function bxor(a, b)
        return XOR8[(a % 256) * 256 + (b % 256)] + XOR8[(floor(a / 256) % 256) * 256 + (floor(b / 256) % 256)] * 256
            + XOR8[(floor(a / 65536) % 256) * 256 + (floor(b / 65536) % 256)] * 65536
            + XOR8[floor(a / 16777216) * 256 + floor(b / 16777216)] * 16777216
    end
    return bxor,
        function(a, b) return floor((a + b - bxor(a, b)) / 2) end,
        function(x, n) return floor(x / POW2[n]) + (x % POW2[n]) * POW2[32 - n] end,
        function(x, n) return floor(x / POW2[n]) end
end
local bitOk, bitLib = pcall(require, 'bit')
local bit = rawget(_G, 'bit32') or (bitOk and type(bitLib) == 'table' and bitLib) or nil
local bxor, band, rrot, rsh
local rot = bit and (bit.rrotate or bit.ror)
if bit and bit.bxor and bit.band and rot and bit.rshift then
    bxor = function(a, b) return bit.bxor(a, b) % MOD end
    band = function(a, b) return bit.band(a, b) % MOD end
    rrot = function(x, n) return rot(x, n) % MOD end
    rsh = function(x, n) return bit.rshift(x, n) % MOD end
else
    bxor, band, rrot, rsh = buildPureOps()
end

local K = {
    0x428a2f98, 0x71374491, 0xb5c0fbcf, 0xe9b5dba5, 0x3956c25b, 0x59f111f1, 0x923f82a4, 0xab1c5ed5, 0xd807aa98, 0x12835b01, 0x243185be, 0x550c7dc3, 0x72be5d74, 0x80deb1fe, 0x9bdc06a7, 0xc19bf174,
    0xe49b69c1, 0xefbe4786, 0x0fc19dc6, 0x240ca1cc, 0x2de92c6f, 0x4a7484aa, 0x5cb0a9dc, 0x76f988da, 0x983e5152, 0xa831c66d, 0xb00327c8, 0xbf597fc7, 0xc6e00bf3, 0xd5a79147, 0x06ca6351, 0x14292967,
    0x27b70a85, 0x2e1b2138, 0x4d2c6dfc, 0x53380d13, 0x650a7354, 0x766a0abb, 0x81c2c92e, 0x92722c85, 0xa2bfe8a1, 0xa81a664b, 0xc24b8b70, 0xc76c51a3, 0xd192e819, 0xd6990624, 0xf40e3585, 0x106aa070,
    0x19a4c116, 0x1e376c08, 0x2748774c, 0x34b0bcb5, 0x391c0cb3, 0x4ed8aa4a, 0x5b9cca4f, 0x682e6ff3, 0x748f82ee, 0x78a5636f, 0x84c87814, 0x8cc70208, 0x90befffa, 0xa4506ceb, 0xbef9a3f7, 0xc67178f2,
}

local function compress(H, block, offset)
    local w = {}
    for i = 1, 16 do
        local p = offset + (i - 1) * 4
        local b1, b2, b3, b4 = block:byte(p, p + 3)
        w[i] = b1 * 16777216 + b2 * 65536 + b3 * 256 + b4
    end
    for i = 17, 64 do
        local v1, v2 = w[i - 15], w[i - 2]
        local s0 = bxor(bxor(rrot(v1, 7), rrot(v1, 18)), rsh(v1, 3))
        local s1 = bxor(bxor(rrot(v2, 17), rrot(v2, 19)), rsh(v2, 10))
        w[i] = (w[i - 16] + s0 + w[i - 7] + s1) % MOD
    end
    local a, b, c, d, e, f, g, h = H[1], H[2], H[3], H[4], H[5], H[6], H[7], H[8]
    for i = 1, 64 do
        local S1 = bxor(bxor(rrot(e, 6), rrot(e, 11)), rrot(e, 25))
        local ch = bxor(g, band(e, bxor(f, g)))
        local t1 = (h + S1 + ch + K[i] + w[i]) % MOD
        local S0 = bxor(bxor(rrot(a, 2), rrot(a, 13)), rrot(a, 22))
        local maj = bxor(band(a, b), band(c, bxor(a, b)))
        local t2 = (S0 + maj) % MOD
        h, g, f, e, d, c, b, a = g, f, e, (d + t1) % MOD, c, b, a, (t1 + t2) % MOD
    end
    local v = { a, b, c, d, e, f, g, h }
    for i = 1, 8 do H[i] = (H[i] + v[i]) % MOD end
end

function M.new()
    local H = { 0x6a09e667, 0xbb67ae85, 0x3c6ef372, 0xa54ff53a, 0x510e527f, 0x9b05688c, 0x1f83d9ab, 0x5be0cd19 }
    local buf, total = '', 0
    local hasher = {}
    function hasher:update(chunk)
        if not chunk or chunk == '' then return self end
        total = total + #chunk
        buf = buf .. chunk
        local pos = 1
        while #buf - pos + 1 >= 64 do
            compress(H, buf, pos)
            pos = pos + 64
        end
        if pos > 1 then buf = buf:sub(pos) end
        return self
    end
    function hasher:finish()
        local bitLen = total * 8
        local padLen = (56 - ((#buf + 1) % 64)) % 64
        local lenBytes = {}
        for i = 0, 7 do
            lenBytes[8 - i] = string.char(bitLen % 256)
            bitLen = math.floor(bitLen / 256)
        end
        local final = buf .. '\128' .. string.rep('\000', padLen) .. table.concat(lenBytes)
        for pos = 1, #final, 64 do compress(H, final, pos) end
        return string.format('%08x%08x%08x%08x%08x%08x%08x%08x', H[1], H[2], H[3], H[4], H[5], H[6], H[7], H[8])
    end
    return hasher
end

function M.hex(str) return M.new():update(str):finish() end

function M.file(path, onChunk)
    local f, err = io.open(path, 'rb')
    if not f then return nil, err end
    local hasher = M.new()
    local ok, res = pcall(function()
        while true do
            local chunk, readErr = f:read(65536)
            if not chunk then if readErr then error(readErr) end; break end
            hasher:update(chunk)
            if onChunk then onChunk() end
        end
        return hasher:finish()
    end)
    f:close()
    return ok and res or nil, not ok and res or nil
end

return M
