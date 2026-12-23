local T = require('test_helper')
local Mock = require('sdk_mock')
local Json = require('FtdskJson')
local Strings = require('FtdskStrings')

local DIR = 'integrations/lightroom/ftdsk.lrplugin/'
local FILES = { 'FtdskApi', 'FtdskSelections', 'FtdskServiceProvider', 'FtdskTransport' }

local function source(name)
    local f = assert(io.open(DIR .. name .. '.lua'))
    local s = f:read('*a')
    f:close()
    return s
end
local function placeholders(text)
    local out = {}
    for p in text:gmatch('%%(.)') do out[#out + 1] = p end
    return table.concat(out)
end

local tests = {
    {
        name = 'both languages have the same texts with the same placeholders',
        fn = function()
            for key, text in pairs(Strings.all.en) do
                T.assertNotNil(Strings.all.lt[key], 'no Lithuanian text: ' .. key)
                T.assertEqual(placeholders(Strings.all.lt[key]), placeholders(text), key)
            end
            for key in pairs(Strings.all.lt) do T.assertNotNil(Strings.all.en[key], 'no English text: ' .. key) end
        end,
    },
    {
        name = 'every text is used and every used text exists',
        fn = function()
            local used, code = {}, ''
            for _, name in ipairs(FILES) do code = code .. source(name) end
            for key in code:gmatch("['\"]([a-z_]+)['\"]") do used[key] = true end
            for key in pairs(Strings.all.en) do T.assertNotNil(used[key], 'unused text: ' .. key) end
            for key in code:gmatch("[^%w_]t%('([a-z_]+)'") do T.assertNotNil(Strings.all.en[key], 'unknown text: ' .. key) end
        end,
    },
    {
        name = 'dialogs and errors take their words only from the strings file',
        fn = function()
            for _, name in ipairs(FILES) do
                local code = source(name)
                for _, call in ipairs({ "throwUserError%(%s*['\"]", "uploadFailed%(%s*['\"]", "LrDialogs%.message%(%s*['\"][^'\"]* ", "title = ['\"]%u%l+ " }) do
                    T.assertNil(code:match(call), name .. ': ' .. call)
                end
            end
        end,
    },
    {
        name = 'an unknown or missing language is English, a wrong key is an error',
        fn = function()
            T.assertEqual(Strings.translator('de')('language'), 'Language:')
            T.assertEqual(Strings.translator(nil)('language'), 'Language:')
            T.assertEqual(Strings.translator('lt')('skipped', 2, '25.0 MB', 'a.jpg'), 'Praleista failų: 2. Leidžiamas dydis – iki 25.0 MB:\na.jpg')
            T.assertEqual(pcall(Strings.translator('en'), 'no_such_text'), false)
        end,
    },
    {
        name = 'publish service settings and publishing errors speak the chosen language',
        fn = function()
            local plus = true
            Mock.setup({ onRequest = function()
                return Json.encode({ account = { email = 'jonas@example.com' }, plus_active = plus, file_limit_bytes = 26214400, plugin = { latest_version = '9.0.0' } }), { status = 200 }
            end })
            local Provider = require('FtdskServiceProvider')
            local f = setmetatable({}, { __index = function() return function(_, args) return args end end })
            local props = { serverUrl = 'http://localhost:8000', language = 'lt', _token = 'tok' }
            local section = Provider.sectionsForTopOfDialog(f, props)[1]
            T.assertEqual(section.title, 'ftdsk paskyra')
            T.assertEqual(section[1][1].title, 'Serverio adresas:')
            T.assertEqual(section[3][3].title, 'Tikrinti ryšį')
            section[3][3].action()
            T.assertEqual(props._status, 'jonas@example.com | ftdsk+ veikia | failas iki 25.0 MB | Yra naujesnė ftdsk įskiepio versija (9.0.0).')
            props._token = ''
            section[3][3].action()
            T.assertEqual(props._status, 'Pirmiausia įrašyk tokeną.')

            props._token, plus = 'tok', false
            local ok, err = pcall(Provider.processRenderedPhotos, nil, { propertyTable = props })
            T.assertEqual(ok, false)
            T.assertNotNil(err:find('USER_ERROR:Įkelti per Lightroom įskiepį galima tik su veikiančiu ftdsk+.', 1, true))
        end,
    },
}

return T.runSuite('FtdskStrings', tests)
