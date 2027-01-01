local T = require('test_helper')
local Mock = require('sdk_mock')
local Json = require('FtdskJson')

-- Catalog that keeps the SDK rules the plugin depends on: writes only inside a gate, a new collection has no
-- localIdentifier until its gate returns, an error rolls the gate back, a taken name gives nil.
local function fakeCatalog(opts)
    local cat = { photos = opts.photos or {}, props = {}, collections = {}, gates = 0, nameLookups = 0, sets = {}, nextId = 100, active = opts.active or {} }
    local gate = nil
    local function needGate(what) if not gate then error(what .. ' outside a write gate') end end

    local function newCollection(name, photos)
        cat.nextId = cat.nextId + 1
        local id, c = cat.nextId, { name = name, items = photos or {} }
        c.getName = function() return c.name end
        c.type = function() return 'LrCollection' end
        c.removeAllPhotos = function() needGate('removeAllPhotos'); c.items = {} end
        c.addPhotos = function(_, list) needGate('addPhotos'); for _, p in ipairs(list) do c.items[#c.items + 1] = p end end
        return setmetatable(c, { __index = function(_, key)
            if key ~= 'localIdentifier' then return nil end
            if gate and gate[c] then error('localIdentifier read inside the creating gate') end
            return id
        end })
    end
    function cat.addOwn(name, photos) local c = newCollection(name, photos); cat.collections[#cat.collections + 1] = c; return c end
    function cat.named(name) for _, c in ipairs(cat.collections) do if c.name == name then return c end end end
    function cat.remove(col) for i, c in ipairs(cat.collections) do if c == col then table.remove(cat.collections, i) end end end

    local function run(fn, busy)
        if busy then return 'aborted' end
        local before, items, props = { unpack(cat.collections) }, {}, {}
        for k, v in pairs(cat.props) do props[k] = v end
        for _, c in ipairs(before) do items[c] = c.items end
        gate, cat.gates = {}, cat.gates + 1
        local ok, err = pcall(fn)
        gate = nil
        if not ok then
            cat.collections, cat.props = before, props
            for c, list in pairs(items) do c.items = list end
            error(err, 0)
        end
        return 'executed'
    end
    function cat:withWriteAccessDo(_, fn, timeout) T.assertNotNil(timeout.timeout); return run(fn, opts.busy) end
    function cat:withPrivateWriteAccessDo(fn, timeout) T.assertNotNil(timeout.timeout); return run(fn, cat.privateBusy) end
    function cat:createCollection(name, parent, canReturnPrior)
        needGate('createCollection')
        T.assertNil(parent)
        T.assertEqual(canReturnPrior, false)
        if cat.named(name) then return nil end
        local c = newCollection(name)
        gate[c] = true
        cat.collections[#cat.collections + 1] = c
        return c
    end
    function cat:getChildCollections() return cat.collections end
    function cat:getChildCollectionSets() return cat.sets end
    function cat:setPropertyForPlugin(plugin, key, value) needGate('setPropertyForPlugin'); T.assertEqual(plugin, _PLUGIN); cat.props[key] = tostring(value) end
    function cat:getPropertyForPlugin(_, key) return cat.props[key] end
    function cat:getAllPhotos() cat.nameLookups = cat.nameLookups + 1; return cat.photos end
    function cat:batchGetFormattedMetadata(photos, keys)
        T.assertEqual(keys[1], 'fileName')
        local out = {}
        for _, p in ipairs(photos) do out[p] = { fileName = p.fileName } end
        return out
    end
    function cat:getActiveSources() return cat.active end
    function cat:getPublishServices(pluginId) T.assertEqual(pluginId, 'sk.ftd.lightroom'); return opts.services or {} end
    return cat
end

local function photo(id, fileName) return { localIdentifier = id, fileName = fileName } end

local nextSource = 0
local function source(kind, name, remoteId, extra)
    nextSource = nextSource + 1
    local s = extra or {}
    s.localIdentifier = nextSource
    s.type = function() return kind end
    s.getName = function() return name end
    s.getRemoteId = function() return remoteId end
    return s
end
-- published: list of { remote id, photo }
local function collection(name, remoteId, published)
    return source('LrPublishedCollection', name, remoteId, { getPublishedPhotos = function()
        local out = {}
        for _, pair in ipairs(published or {}) do
            out[#out + 1] = { getRemoteId = function() return pair[1] end, getPhoto = function() return pair[2] end }
        end
        return out
    end })
end
local function set(name, remoteId, children)
    return source('LrPublishedCollectionSet', name, remoteId, { getChildCollections = function() return children end })
end
local function service(collections, sets, language)
    return {
        getPublishSettings = function() return { serverUrl = 'http://localhost:8000', language = language or 'en' } end,
        getChildCollections = function() return collections or {} end,
        getChildCollectionSets = function() return sets or {} end,
    }
end

local function guest(email, marks, submittedAt)
    local list = {}
    for i, m in ipairs(marks) do list[i] = { id = m[1], name = m[2] } end
    return { guest_id = 'g-' .. email, email = email, submitted_at = submittedAt or Json.NULL, limit = Json.NULL, photos = list }
end

-- Runs the menu command. `selections` is what the server answers; `press` is the button in the gallery dialog.
local function runMenu(catalog, selections, opts)
    opts = opts or {}
    local seen = { dialogs = {}, errors = {}, chooser = nil, errorDialogs = 0 }
    local state = Mock.setup({ prefs = { language = opts.prefsLanguage }, onRequest = function(method, url)
        T.assertEqual(method, 'GET')
        if opts.response then return opts.response(url) end
        return Json.encode({ selections = selections }), { status = 200 }
    end })
    local extra = {
        LrApplication = { activeCatalog = function() return catalog end },
        LrBinding = { makePropertyTable = function() return {} end },
        LrStringUtils = { lower = string.lower },
        LrFunctionContext = { postAsyncTaskWithContext = function(_, fn)
            local ok, err = pcall(fn, {})
            if not ok then seen.errors[#seen.errors + 1] = tostring(err) end
        end },
        LrProgressScope = function() return { isCanceled = function() return opts.cancel or false end, done = function() end } end,
        LrDialogs = {
            message = function(title, info) state.dialogs[#state.dialogs + 1] = { title = title, message = info } end,
            attachErrorDialogToFunctionContext = function() seen.errorDialogs = seen.errorDialogs + 1 end,
            presentModalDialog = function(args)
                seen.dialogs[#seen.dialogs + 1] = args
                if not seen.chooser then
                    seen.chooser = args.contents.bind_to_object
                    if opts.pick then seen.chooser.index = opts.pick end
                    return opts.press or 'ok'
                end
                return 'ok'
            end,
        },
        LrView = {
            bind = function(k) return { bind = k } end,
            osFactory = function() return setmetatable({}, { __index = function() return function(_, args) return args end end }) end,
        },
    }
    local base = _G.import
    _G.import = function(name) return extra[name] or base(name) end
    _G._PLUGIN = { id = 'sk.ftd.lightroom' }
    package.loaded.FtdskSelections, package.loaded.FtdskSelectionsMenu = nil, nil
    if not opts.noToken then require('FtdskTransport').storeToken('http://localhost:8000', 'tok-sel') end
    require('FtdskSelectionsMenu')
    seen.state = state
    seen.report = seen.dialogs[2] and seen.dialogs[2].contents[1].title or nil
    return seen
end

local function ids(col)
    local out = {}
    for _, p in ipairs(col.items) do out[#out + 1] = tostring(p.localIdentifier) end
    return table.concat(out, ',')
end

local tests = {
    {
        name = 'the menu item of Info.lua points to an existing script',
        fn = function()
            local info = assert(loadfile('integrations/lightroom/ftdsk.lrplugin/Info.lua'))()
            T.assertEqual(#info.LrLibraryMenuItems, 1)
            T.assertNotNil(io.open('integrations/lightroom/ftdsk.lrplugin/' .. info.LrLibraryMenuItems[1].file))
        end,
    },
    {
        name = 'every guest gets a collection with the photos of all sections, submitted or not',
        fn = function()
            local a, b, c = photo(1, 'A.CR3'), photo(2, 'B.CR3'), photo(3, 'C.CR3')
            local gallery = set('Wedding', 'alb1', {
                collection('Morning', 'alb1/Morning', { { '01A', a }, { '01B', b } }),
                collection('Evening', 'alb1/Evening', { { '01C', c }, { nil, photo(9, 'new.CR3') } }),
            })
            local cat = fakeCatalog({ photos = { a, b, c }, services = { service({}, { gallery }) } })
            local seen = runMenu(cat, {
                guest('ieva@example.com', { { '01C', 'Evening/C.jpg' }, { '01A', 'Morning/A.jpg' } }, '2026-12-20T18:00:00+00:00'),
                guest('jonas@example.com', { { '01B', 'Morning/B.jpg' } }),
            })
            T.assertEqual(#seen.errors, 0, seen.errors[1])
            T.assertEqual(seen.state.httpCalls[1].url, 'http://localhost:8000/api/v1/albums/alb1/selections')
            T.assertEqual(ids(cat.named('ftdsk · Wedding · ieva@example.com')), '3,1')
            T.assertEqual(ids(cat.named('ftdsk · Wedding · jonas@example.com')), '2')
            T.assertEqual(cat.nameLookups, 0, 'published ids are enough')
            T.assertNotNil(seen.report:find('ieva@example.com: 2 photo(s), submitted', 1, true))
            T.assertNotNil(seen.report:find('jonas@example.com: 1 photo(s)', 1, true))
            T.assertNotContains(seen.report, 'jonas@example.com: 1 photo(s), submitted')
            T.assertNotContains(table.concat(seen.state.logs, '\n'), 'example.com', 'guest email in the log')
        end,
    },
    {
        name = 'running again replaces the contents of the same collection, even renamed',
        fn = function()
            local a, b = photo(1, 'A.CR3'), photo(2, 'B.CR3')
            local cat = fakeCatalog({ services = { service({ collection('Wedding', 'alb1', { { '01A', a }, { '01B', b } }) }) } })
            runMenu(cat, { guest('ieva@example.com', { { '01A', 'A.jpg' } }) })
            local col = cat.named('ftdsk · Wedding · ieva@example.com')
            col.name = 'Ieva album'
            local again = guest('ieva@example.com', { { '01B', 'B.jpg' } })
            again.guest_id = 'g-came-back'
            runMenu(cat, { again })
            T.assertEqual(#cat.collections, 1)
            T.assertEqual(ids(col), '2')
        end,
    },
    {
        name = 'a collection moved into a set is still found; one interrupted before its id was saved is not duplicated',
        fn = function()
            local a, b = photo(1, 'A.CR3'), photo(2, 'B.CR3')
            local cat = fakeCatalog({ services = { service({ collection('Wedding', 'alb1', { { '01A', a }, { '01B', b } }) }) } })
            cat.privateBusy = true
            T.assertEqual(#runMenu(cat, { guest('ieva@example.com', { { '01A', 'A.jpg' } }) }).errors, 0)
            cat.privateBusy = false
            runMenu(cat, { guest('ieva@example.com', { { '01B', 'B.jpg' } }), guest('jonas@example.com', { { '01A', 'A.jpg' } }) })
            T.assertEqual(#cat.collections, 2)
            T.assertEqual(ids(cat.named('ftdsk · Wedding · ieva@example.com')), '2')

            local moved = cat.named('ftdsk · Wedding · jonas@example.com')
            cat.remove(moved)
            cat.sets = { { getChildCollections = function() return { moved } end, getChildCollectionSets = function() return {} end } }
            runMenu(cat, { guest('jonas@example.com', { { '01B', 'B.jpg' } }) })
            T.assertEqual(ids(moved), '2')
            T.assertEqual(#cat.collections, 1)
        end,
    },
    {
        name = 'a deleted collection is created again',
        fn = function()
            local a = photo(1, 'A.CR3')
            local cat = fakeCatalog({ services = { service({ collection('Wedding', 'alb1', { { '01A', a } }) }) } })
            runMenu(cat, { guest('ieva@example.com', { { '01A', 'A.jpg' } }) })
            cat.remove(cat.collections[1])
            runMenu(cat, { guest('ieva@example.com', { { '01A', 'A.jpg' } }) })
            T.assertEqual(ids(cat.named('ftdsk · Wedding · ieva@example.com')), '1')
        end,
    },
    {
        name = 'no marks: the old collection is emptied, a new one is not created; a removed guest keeps theirs',
        fn = function()
            local a = photo(1, 'A.CR3')
            local cat = fakeCatalog({ services = { service({ collection('Wedding', 'alb1', { { '01A', a } }) }) } })
            runMenu(cat, { guest('ieva@example.com', { { '01A', 'A.jpg' } }), guest('removed@example.com', { { '01A', 'A.jpg' } }) })
            runMenu(cat, { guest('ieva@example.com', {}), guest('new@example.com', {}) })
            T.assertEqual(#cat.collections, 2)
            T.assertEqual(ids(cat.named('ftdsk · Wedding · ieva@example.com')), '')
            T.assertEqual(ids(cat.named('ftdsk · Wedding · removed@example.com')), '1')
        end,
    },
    {
        name = 'a collection with the same name that is not ours is never touched',
        fn = function()
            local a, own = photo(1, 'A.CR3'), photo(7, 'own.CR3')
            local one, two = collection('Wedding', 'alb1', { { '01A', a } }), collection('Wedding', 'alb2', { { '01X', photo(5, 'X.CR3') } })
            local cat = fakeCatalog({ services = { service({ one, two }) } })
            local mine = cat.addOwn('ftdsk · Wedding · ieva@example.com', { own })
            runMenu(cat, { guest('ieva@example.com', { { '01A', 'A.jpg' } }) }, { pick = 1 })
            local second = runMenu(cat, { guest('ieva@example.com', { { '01X', 'X.jpg' } }) }, { pick = 2 }).report
            T.assertEqual(ids(mine), '7')
            T.assertEqual(ids(cat.named('ftdsk · Wedding · ieva@example.com (2)')), '1')
            T.assertEqual(ids(cat.named('ftdsk · Wedding · ieva@example.com (3)')), '5')
            T.assertNotNil(second:find('Collection: ftdsk · Wedding · ieva@example.com (3)', 1, true), 'the report names the real collection')
        end,
    },
    {
        name = 'an unknown id is looked up by name: no folder, no extension, any case, exactly one match',
        fn = function()
            local one, twinA, twinB, numbered = photo(1, 'img_1.CR3'), photo(2, 'IMG_2.CR3'), photo(3, 'IMG_2.JPG'), photo(4, 'IMG_4 (2).CR3')
            local dotted, triplet, other = photo(5, 'shoot.final.CR3'), photo(6, 'IMG_2.TIF'), photo(7, 'shoot.other.CR3')
            local cat = fakeCatalog({
                photos = { one, twinA, twinB, numbered, dotted, triplet, other },
                services = { service({ collection('Wedding', 'alb1', {}) }) },
            })
            local seen = runMenu(cat, { guest('ieva@example.com', {
                { '01A', 'Vakaras/IMG_1.jpg' }, { '01B', 'IMG_2.jpg' }, { '01C', 'IMG_3.jpg' }, { '01D', 'IMG_4 (2).jpg' }, { '01E', 'shoot.final.jpg' },
            }) })
            T.assertEqual(#seen.errors, 0, seen.errors[1])
            T.assertEqual(ids(cat.named('ftdsk · Wedding · ieva@example.com')), '1,5')
            T.assertNotNil(seen.report:find('(3):\nIMG_2.jpg\nIMG_3.jpg\nIMG_4 (2).jpg', 1, true))
            T.assertNotContains(seen.report, 'Vakaras/IMG_1.jpg')
        end,
    },
    {
        name = 'a section dragged out of its set stays in its gallery, and one dragged to another set is still found by id',
        fn = function()
            local a, twin, b = photo(1, 'A.CR3'), photo(2, 'A.JPG'), photo(3, 'B.CR3')
            local wedding = set('Wedding', 'alb1', { collection('Evening', 'alb1/Evening', {}) })
            local other = set('Other', 'alb2', { collection('Morning', 'alb1/Morning', { { '01A', a } }) })
            local cat = fakeCatalog({ photos = { a, twin, b }, services = { service({ collection('Party', 'alb1/Party', { { '01B', b } }) }, { wedding, other }) } })
            local seen = runMenu(cat, { guest('ieva@example.com', { { '01A', 'Morning/A.jpg' }, { '01B', 'Party/B.jpg' } }) })
            T.assertEqual(#seen.dialogs[1].contents[1].items, 2)
            T.assertEqual(ids(cat.named('ftdsk · Wedding · ieva@example.com')), '1,3')
            T.assertEqual(cat.nameLookups, 0)
        end,
    },
    {
        name = 'one catalog photo published in two sections is added once',
        fn = function()
            local a = photo(1, 'A.CR3')
            local gallery = set('Wedding', 'alb1', { collection('M', 'alb1/M', { { '01A', a } }), collection('E', 'alb1/E', { { '01B', a } }) })
            local cat = fakeCatalog({ services = { service({}, { gallery }) } })
            runMenu(cat, { guest('ieva@example.com', { { '01A', 'M/A.jpg' }, { '01B', 'E/A.jpg' } }) })
            T.assertEqual(ids(cat.collections[1]), '1')
        end,
    },
    {
        name = 'the dialog starts at the gallery in view and lists only published ones',
        fn = function()
            local section = collection('Morning', 'alb2/Morning', {})
            local cat = fakeCatalog({
                active = { 'kAllPhotos', section },
                services = { service({}, { set('Zero', 'alb0', {}), set('Second', 'alb2', { section }) }), service({ collection('Never published', nil, {}) }) },
            })
            local seen = runMenu(cat, {}, { press = 'cancel' })
            local items = seen.dialogs[1].contents[1].items
            T.assertEqual(#items, 2)
            T.assertEqual(items[seen.chooser.index].title, 'Second')
            T.assertEqual(#seen.state.httpCalls, 0, 'cancel asks the server nothing')
            local first, last = set('First', 'alb1', {}), set('Last', 'alb2', {})
            local viewingSet = fakeCatalog({ active = { last }, services = { service({}, { first, last }) } })
            T.assertEqual(runMenu(viewingSet, {}, { press = 'cancel' }).chooser.index, 2)
        end,
    },
    {
        name = 'nothing published, no lists, no token and a server refusal are explained and change nothing',
        fn = function()
            local empty = runMenu(fakeCatalog({}), {})
            T.assertNotNil(empty.state.dialogs[1].message:find('Publish a gallery', 1, true))

            local cat = fakeCatalog({ services = { service({ collection('Wedding', 'alb1', {}) }) } })
            T.assertNotNil(runMenu(cat, {}).state.dialogs[1].message:find('No guest', 1, true))
            local noToken = runMenu(cat, {}, { noToken = true })
            T.assertNotNil(noToken.errors[1]:find('USER_ERROR:Missing ftdsk API token', 1, true))
            T.assertEqual(noToken.errorDialogs, 1, 'without it Lightroom shows no error')
            local refused = runMenu(cat, nil, { response = function() return '{"error":"not_found","message":"No such album."}', { status = 404 } end })
            T.assertNotNil(refused.errors[1]:find('USER_ERROR:Could not get guest selections: No such album.', 1, true))
            T.assertEqual(cat.gates, 0)
        end,
    },
    {
        name = 'dialogs follow the language of the publish service, the collection name does not',
        fn = function()
            local cat = fakeCatalog({ services = { service({ collection('Vestuvės', 'alb1', { { '01A', photo(1, 'A.CR3') } }) }, nil, 'lt') } })
            local seen = runMenu(cat, { guest('ieva@example.com', { { '01A', 'A.jpg' }, { '01B', 'B.jpg' } }, '2026-12-20T18:00:00+00:00') }, { prefsLanguage = 'en' })
            T.assertEqual(seen.dialogs[1].actionVerb .. ', ' .. seen.dialogs[1].cancelVerb, 'Gauti atrankas, Atšaukti')
            T.assertNotNil(runMenu(fakeCatalog({}), {}, { prefsLanguage = 'lt' }).state.dialogs[1].message:find('Pirmiausia', 1, true))
            T.assertEqual(seen.report, table.concat({
                'ieva@example.com: nuotraukų – 1, atranka pateikta',
                'Kolekcija: ftdsk · Vestuvės · ieva@example.com',
                'Šiame kataloge nerasta arba tokį vardą turi kelios nuotraukos (1):\nB.jpg',
            }, '\n\n'))
            local mixed = fakeCatalog({ services = { service({ collection('First', 'alb1', {}) }, nil, 'en'), service({ collection('Second', 'alb2', {}) }, nil, 'lt') } })
            T.assertEqual(runMenu(mixed, { guest('ieva@example.com', {}) }, { pick = 2 }).report, 'ieva@example.com: nuotraukų – 0')
            local headers = seen.state.httpCalls[1].headers
            T.assertEqual(headers[3].field .. '=' .. headers[3].value, 'Accept-Language=lt')
        end,
    },
    {
        name = 'a busy catalog and a cancelled run leave everything as it was',
        fn = function()
            local gallery = collection('Wedding', 'alb1', { { '01A', photo(1, 'A.CR3') } })
            local marks = { guest('ieva@example.com', { { '01A', 'A.jpg' } }) }
            local busy = fakeCatalog({ busy = true, services = { service({ gallery }) } })
            T.assertNotNil(runMenu(busy, marks).errors[1]:find('USER_ERROR:Lightroom is busy', 1, true))
            local cat = fakeCatalog({ services = { service({ gallery }) } })
            local cancelled = runMenu(cat, marks, { cancel = true })
            T.assertEqual(#cancelled.errors, 0)
            T.assertEqual(#cat.collections, 0)
            T.assertNil(cancelled.report)
        end,
    },
    {
        name = 'rejects non-https serverUrl in en and lt without HTTP calls',
        fn = function()
            for _, case in ipairs({ { lang = 'en', marker = 'https://' }, { lang = 'lt', marker = 'leidžiamas' } }) do
                local badService = {
                    getPublishSettings = function() return { serverUrl = 'http://ftdsk.com', language = case.lang } end,
                    getChildCollections = function() return { collection('Wedding', 'alb1', {}) } end,
                    getChildCollectionSets = function() return {} end,
                }
                local seen = runMenu(fakeCatalog({ services = { badService } }), {})
                T.assertEqual(#seen.state.httpCalls, 0)
                T.assertEqual(#seen.errors, 1)
                T.assertNotNil(seen.errors[1]:find('USER_ERROR:', 1, true))
                T.assertNotNil(seen.errors[1]:find(case.marker, 1, true))
            end
        end,
    },
}

return T.runSuite('FtdskSelections', tests)
