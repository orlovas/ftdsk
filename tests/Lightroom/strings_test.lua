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
            local used, code = {}, source('FtdskStrings')
            for _, name in ipairs(FILES) do code = code .. source(name) end
            for key in code:gmatch("['\"]([a-z_]+)['\"]") do used[key] = true end
            for key in pairs(Strings.all.en) do T.assertNotNil(used[key], 'unused text: ' .. key) end
            for key in code:gmatch("[^%w_]t%('([a-z_]+)'") do T.assertNotNil(Strings.all.en[key], 'unknown text: ' .. key) end
        end,
    },
    {
        name = 'no words for the photographer are written outside the strings file',
        fn = function()
            -- Everything in quotes that looks like words: starts with a capital letter or has a space between letters.
            local technical = {
                ['Authorization'] = true, ['Bearer '] = true, ['Accept'] = true, ['Accept-Language'] = true, ['Content-Type'] = true,
                ['English'] = true, ['Lietuvių'] = true, -- a language is named in itself
                ['HTTP '] = true, ['%.1f MB'] = true, ['transport is required'] = true, ['baseUrl is required'] = true, -- for the developer
                ['Unable to read file for hashing'] = true, -- a rare read error, not translated
                ['ftdsk guest selections'] = true, -- task name in the Lightroom debugger
            }
            for _, name in ipairs(FILES) do
                for line in source(name):gmatch('[^\n]+') do
                    local code = line:gsub('%s*%-%-.*$', '')
                    for text in code:gmatch("'([^']*)'") do
                        local words = text:find('^%u%l') or text:find('%a %a')
                        local module = text:find('^Lr%u') or text:find('^Ftdsk%u')
                        T.assertEqual(not words or module ~= nil or technical[text] == true, true, name .. ': ' .. text)
                    end
                end
            end
        end,
    },
    {
        name = 'an unknown or missing language is English, a wrong key is an error',
        fn = function()
            T.assertEqual(Strings.translator('de')('language'), 'Language:')
            T.assertEqual(Strings.translator(nil)('language'), 'Language:')
            T.assertEqual(Strings.translator('lt')('skipped', 2, '25.0 MB', 'a.jpg'), 'Praleisti failai (2), didesni nei 25.0 MB:\na.jpg')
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
            T.assertEqual(Provider.getCollectionBehaviorInfo(props).defaultCollectionName, 'Galerija')
            section[3][3].action()
            T.assertEqual(props._status, 'jonas@example.com | ftdsk+ galioja | failas iki 25.0 MB | Yra naujesnė ftdsk įskiepio versija (9.0.0).')
            props.language = 'en'
            section[3][3].action()
            T.assertEqual(props._status, 'jonas@example.com | ftdsk+ active | max 25.0 MB | A newer ftdsk plugin version (9.0.0) is available.', 'changed while the dialog is open')
            props.language, props._token = 'lt', ''
            section[3][3].action()
            T.assertEqual(props._status, 'Pirmiausia įklijuok tokeną.')

            props._token, plus = 'tok', false
            local ok, err = pcall(Provider.processRenderedPhotos, nil, { propertyTable = props })
            T.assertEqual(ok, false)
            T.assertNotNil(err:find('USER_ERROR:Įkelti per Lightroom įskiepį galima tik su galiojančiu ftdsk+.', 1, true))
        end,
    },
    {
        name = 'the language reaches every hook: startup, publishing, renaming, deleting, the network',
        fn = function()
            local answer = function() return '<html>', { status = 200 } end
            local state = Mock.setup({ prefs = { serverUrl = 'http://localhost:8000', language = 'lt' }, onRequest = function(...) return answer(...) end,
                collectionsByLocalId = { [7] = { getRemoteId = function() return 'alb1' end, getParent = function() end } } })
            local Provider, Transport = require('FtdskServiceProvider'), require('FtdskTransport')
            local lt = { serverUrl = 'http://localhost:8000', language = 'lt' }
            local function fails(text, fn, ...)
                local ok, err = pcall(fn, ...)
                T.assertEqual(ok, false, text)
                T.assertNotNil(tostring(err):find('USER_ERROR:' .. text, 1, true), text .. ' <> ' .. tostring(err))
            end
            local rename = function(name, id) return Provider.renamePublishedCollection(lt, { name = name, remoteId = id }) end
            local delete = function() return Provider.deletePhotosFromPublishedCollection(lt, { '01A' }, function() end, 7) end

            fails('Nėra ftdsk tokeno.', rename, 'Nauja', 'alb1')
            Transport.storeToken('http://localhost:8000', 'tok')
            fails('Nepavyko pervadinti ftdsk galerijos: Netikėtas serverio atsakymas (HTTP 200)', rename, 'Nauja', 'alb1')
            fails('Nepavyko pervadinti ftdsk skyriaus: ', rename, 'Naujas', 'alb1/Senas')
            fails('Netinkamas skyriaus pavadinimas', rename, 'a/b', 'alb1/Senas')
            fails('Nepavyko perkelti nuotraukos į ftdsk šiukšlinę: ', delete)
            answer = function() return nil, {} end
            fails('Nepavyko prisijungti prie ftdsk: Nepavyko susisiekti su serveriu', Provider.processRenderedPhotos, nil, { propertyTable = lt })

            local minimum = '9.0.0'
            answer = function() return Json.encode({ plus_active = true, plugin = { minimum_version = minimum } }), { status = 200 } end
            fails('Ši ftdsk įskiepio versija', Provider.processRenderedPhotos, nil, { propertyTable = lt })
            Transport.checkStartup()
            T.assertNotNil(state.dialogs[1].message:find('Ši ftdsk įskiepio versija', 1, true))

            minimum = '0.1.0'
            local collection = { getName = function() return '..' end, getParent = function() return { getRemoteId = function() return 'alb1' end } end }
            fails('Netinkamas skyriaus pavadinimas', Provider.processRenderedPhotos, nil, { propertyTable = lt, publishedCollection = collection })
            T.assertEqual(pcall(Provider.renamePublishedCollection, nil, { name = 'x', remoteId = 'alb1' }), false)
        end,
    },
}

return T.runSuite('FtdskStrings', tests)
