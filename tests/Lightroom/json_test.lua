local T = require('test_helper')
local Json = require('FtdskJson')

local tests = {
    {
        name = 'encodes primitives and large integers without scientific notation',
        fn = function()
            T.assertEqual(Json.encode(nil), 'null')
            T.assertEqual(Json.encode(Json.NULL), 'null')
            T.assertEqual(Json.encode(true), 'true')
            T.assertEqual(Json.encode(false), 'false')
            T.assertEqual(Json.encode(0), '0')
            T.assertEqual(Json.encode(26214400), '26214400')
            T.assertEqual(Json.encode(5242880), '5242880')
            T.assertEqual(Json.encode('hello'), '"hello"')
        end,
    },
    {
        name = 'encodes escapes and control bytes',
        fn = function()
            local encoded = Json.encode('a"b\\c\nd\te\001')
            T.assertEqual(encoded, [["a\"b\\c\nd\te\u0001"]])
            local decoded = Json.decode(encoded)
            T.assertEqual(decoded, 'a"b\\c\nd\te\001')
        end,
    },
    {
        name = 'encodes empty table as object and arrays as arrays',
        fn = function()
            T.assertEqual(Json.encode({}), '{}')
            T.assertEqual(Json.encode({ 1, 2, 3 }), '[1,2,3]')
            T.assertEqual(Json.encode({ b = 2, a = 1 }), '{"a":1,"b":2}')
        end,
    },
    {
        name = 'decodes objects, arrays, null, and unicode surrogate pairs',
        fn = function()
            local obj, err = Json.decode('{"id":"01J","upload":null,"ok":true,"n":42,"items":["x",null],"emoji":"\\uD83D\\uDCF7","lt":"\\u0105"}')
            T.assertNil(err)
            T.assertEqual(obj.id, '01J')
            T.assertNil(obj.upload)
            T.assertEqual(obj.ok, true)
            T.assertEqual(obj.n, 42)
            T.assertEqual(obj.items[1], 'x')
            T.assertEqual(obj.items[2], Json.NULL)
            T.assertEqual(obj.emoji, '\240\159\147\183')
            T.assertEqual(obj.lt, '\196\133')
        end,
    },
    {
        name = 'decodes floats and scientific notation',
        fn = function()
            local v, err = Json.decode('{"a":-12.5,"b":1.5e2}')
            T.assertNil(err)
            T.assertEqual(v.a, -12.5)
            T.assertEqual(v.b, 150)
        end,
    },
    {
        name = 'encodes floats and rejects non-finite, circular, or non-string keys',
        fn = function()
            T.assertEqual(Json.encode(1.5), '1.5')
            local ok1 = pcall(Json.encode, 0 / 0)
            local ok2 = pcall(Json.encode, math.huge)
            local cyc = {}
            cyc.self = cyc
            local ok3 = pcall(Json.encode, cyc)
            local ok4 = pcall(Json.encode, { [true] = 1 })
            T.assertEqual(ok1, false)
            T.assertEqual(ok2, false)
            T.assertEqual(ok3, false)
            T.assertEqual(ok4, false)
        end,
    },
    {
        name = 'decodes escaped slashes in URLs and rejects malformed json',
        fn = function()
            local v, err = Json.decode([[{"url":"https:\/\/ftd.sk\/a\/b"}]])
            T.assertNil(err)
            T.assertEqual(v.url, 'https://ftd.sk/a/b')
            local bad = { '', '{', '[1,]', '{"a":}', '{"a":01}', '"unterminated', '{"a":1} trailing' }
            for _, s in ipairs(bad) do
                local res, berr = Json.decode(s)
                T.assertNil(res, 'Should fail for ' .. s)
                T.assertNotNil(berr)
            end
        end,
    },
}

return T.runSuite('FtdskJson', tests)
