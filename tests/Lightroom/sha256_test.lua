local T = require('test_helper')
local Sha = require('FtdskSha256')

local tests = {
    {
        name = 'matches NIST FIPS 180-4 empty and abc vectors',
        fn = function()
            T.assertEqual(Sha.hex(''), 'e3b0c44298fc1c149afbf4c8996fb92427ae41e4649b934ca495991b7852b855')
            T.assertEqual(Sha.hex('abc'), 'ba7816bf8f01cfea414140de5dae2223b00361a396177a9cb410ff61f20015ad')
        end,
    },
    {
        name = 'matches NIST 448-bit and 896-bit block boundary vectors',
        fn = function()
            T.assertEqual(
                Sha.hex('abcdbcdecdefdefgefghfghighijhijkijkljklmklmnlmnomnopnopq'),
                '248d6a61d20638b8e5c026930c3e6039a33ce45964ff2167f6ecedd419db06c1'
            )
            T.assertEqual(
                Sha.hex('abcdefghbcdefghicdefghijdefghijkefghijklfghijklmghijklmnhijklmnoijklmnopjklmnopqklmnopqrlmnopqrsmnopqrstnopqrstu'),
                'cf5b16a778af8380036ce59e7b0492370b249b11e8f07a51afac45037afee9d1'
            )
        end,
    },
    {
        name = 'matches 1000000 a vector and streaming chunks',
        fn = function()
            local h = Sha.new()
            for _ = 1, 1000 do
                h:update(string.rep('a', 1000))
            end
            T.assertEqual(h:finish(), 'cdc76e5c9914fb9281a1c7e284d73e67f1809a48a497200e046d39ccc7112cd0')
        end,
    },
    {
        name = 'hashes binary file in chunks cleanly and invokes chunk callback',
        fn = function()
            local tmp = os.tmpname()
            local f = assert(io.open(tmp, 'wb'))
            local data = string.rep('\000\255\128\064abc', 15000)
            f:write(data)
            f:close()
            local chunks = 0
            local ok, res = pcall(function()
                local hex, err = Sha.file(tmp, function() chunks = chunks + 1 end)
                T.assertNil(err)
                T.assertEqual(hex, Sha.hex(data))
                T.assertEqual(chunks, 2)
            end)
            os.remove(tmp)
            if not ok then error(res) end
        end,
    },
    {
        name = 'returns nil and error for missing file',
        fn = function()
            local hex, err = Sha.file('/nonexistent/ftdsk-missing-file-12345.jpg')
            T.assertNil(hex)
            T.assertNotNil(err)
        end,
    },
}

return T.runSuite('FtdskSha256', tests)
