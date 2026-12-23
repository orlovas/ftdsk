-- Guest selections from ftdsk as ordinary Lightroom collections, one per guest (L5; matching rules: docs/api.md).
local LrApplication, LrBinding, LrDialogs, LrErrors, LrFunctionContext, LrPrefs, LrProgressScope, LrStringUtils, LrTasks, LrView =
    import('LrApplication'), import('LrBinding'), import('LrDialogs'), import('LrErrors'), import('LrFunctionContext'),
    import('LrPrefs'), import('LrProgressScope'), import('LrStringUtils'), import('LrTasks'), import('LrView')
local FtdskApi, FtdskSha256, FtdskStrings, FtdskTransport = require('FtdskApi'), require('FtdskSha256'), require('FtdskStrings'), require('FtdskTransport')

local M = {}
local WRITE_TIMEOUT, MAX_NAMESAKES = { timeout = 30 }, 99

-- Galleries published from this catalog. `members` holds local ids, to recognise the one the photographer is looking at.
local function publishedGalleries(catalog)
    local list, byAlbum = {}, {}
    for _, service in ipairs(catalog:getPublishServices(_PLUGIN.id)) do
        local settings = service:getPublishSettings()
        local function add(source, collections)
            local albumId = FtdskApi.parseRemoteId(source:getRemoteId())
            if not albumId then return end
            local g = byAlbum[albumId]
            if not g then
                g = { id = albumId, title = source:getName(), settings = settings, collections = {}, members = {} }
                byAlbum[albumId], list[#list + 1] = g, g
            end
            g.members[source.localIdentifier] = true
            for _, c in ipairs(collections) do g.collections[#g.collections + 1], g.members[c.localIdentifier] = c, true end
        end
        -- Sets first: a section dragged out of its set belongs to the set's gallery and must not name it.
        for _, set in ipairs(service:getChildCollectionSets()) do add(set, set:getChildCollections()) end
        for _, c in ipairs(service:getChildCollections()) do add(c, { c }) end
    end
    return list
end

local function activeIndex(catalog, galleries)
    for _, source in ipairs(catalog:getActiveSources()) do
        -- "All Photographs" and the like are string constants, not objects.
        local kind = type(source) ~= 'string' and source:type() or nil
        if kind == 'LrPublishedCollection' or kind == 'LrPublishedCollectionSet' then
            for i, g in ipairs(galleries) do if g.members[source.localIdentifier] then return i end end
        end
    end
    return 1
end

local function chooseGallery(t, context, catalog, galleries)
    local props, items, f = LrBinding.makePropertyTable(context), {}, LrView.osFactory()
    props.index = activeIndex(catalog, galleries)
    for i, g in ipairs(galleries) do items[i] = { title = g.title, value = i } end
    local answer = LrDialogs.presentModalDialog({
        title = t('selections_title'),
        actionVerb = t('selections_get'),
        cancelVerb = t('cancel'),
        contents = f:column {
            bind_to_object = props,
            f:popup_menu { value = LrView.bind('index'), items = items, width_in_chars = 40 },
            f:static_text { title = t('selections_note'),
                width_in_chars = 50, height_in_lines = -1 },
        },
    })
    return answer == 'ok' and galleries[props.index] or nil
end

-- File name without folder and extension: the catalog may hold IMG_1.CR3 for ftdsk's IMG_1.jpg.
local function stem(name)
    local leaf = tostring(name):match('[^/]+$') or ''
    return LrStringUtils.lower(leaf:match('^(.+)%.[^.]*$') or leaf)
end
-- "IMG_1 (2)": the number was added by ftdsk, so the name says nothing about the original file.
local function isNumbered(key) return key:match('%s%(%d+%)$') ~= nil end

-- stem → photo, or false when several photos in the catalog share it.
local function photosByStem(catalog, wanted)
    local found, seen = {}, 0
    for photo, meta in pairs(catalog:batchGetFormattedMetadata(catalog:getAllPhotos(), { 'fileName' })) do
        local key = stem(meta.fileName)
        if wanted[key] then found[key] = found[key] == nil and photo or false end
        seen = seen + 1
        if seen % 1000 == 0 then LrTasks.yield() end
    end
    return found
end

-- Remote photo id → photo. The other galleries are read only when this one does not know every id: a section can be
-- dragged to another set, and the name is a fallback for photos that were never published from this catalog.
local function photosByRemoteId(galleries, gallery, selections)
    local published = {}
    local function read(g)
        for _, c in ipairs(g.collections) do
            for _, p in ipairs(c:getPublishedPhotos()) do
                local id = p:getRemoteId()
                if id then published[id] = p:getPhoto() end
            end
        end
    end
    local function complete()
        for _, s in ipairs(selections) do
            for _, p in ipairs(s.photos) do if not published[p.id] then return false end end
        end
        return true
    end
    read(gallery)
    if not complete() then
        for _, g in ipairs(galleries) do if g ~= gallery then read(g) end end
    end
    return published
end

local function matchPhotos(catalog, galleries, gallery, selections)
    local published, wanted, guests = photosByRemoteId(galleries, gallery, selections), {}, {}
    for _, s in ipairs(selections) do
        for _, p in ipairs(s.photos) do
            local key = stem(p.name)
            if not published[p.id] and not isNumbered(key) then wanted[key] = true end
        end
    end
    local byStem = next(wanted) and photosByStem(catalog, wanted) or {}
    for _, s in ipairs(selections) do
        local photos, missing, added = {}, {}, {}
        for _, p in ipairs(s.photos) do
            local photo = published[p.id] or byStem[stem(p.name)]
            if not photo then
                missing[#missing + 1] = p.name
            elseif not added[photo.localIdentifier] then
                added[photo.localIdentifier] = true
                photos[#photos + 1] = photo
            end
        end
        guests[#guests + 1] = { email = s.email, submitted = s.submitted_at ~= nil, photos = photos, missing = missing }
    end
    return guests
end

-- Every ordinary collection by local id, and the top-level ones by name.
local function ordinaryCollections(catalog)
    local byId, byName = {}, {}
    local function walk(parent)
        for _, c in ipairs(parent:getChildCollections()) do
            byId[c.localIdentifier] = c
            if parent == catalog then byName[c:getName()] = c end
        end
        for _, set in ipairs(parent:getChildCollectionSets()) do walk(set) end
    end
    walk(catalog)
    return byId, byName
end

-- A collection with the same name that is not bound to this guest is the photographer's or another gallery's: never reuse it.
local function createCollection(t, catalog, base)
    for n = 1, MAX_NAMESAKES do
        local name = n == 1 and base or string.format('%s (%d)', base, n)
        local collection = catalog:createCollection(name, nil, false)
        if collection then return collection, name end
    end
    LrErrors.throwUserError(t('collection_failed', base))
end

local function saveCollections(t, catalog, gallery, guests)
    local byId, byName = ordinaryCollections(catalog)
    local created = {}
    for _, g in ipairs(guests) do
        -- Bound to gallery and email: a guest removed on ftdsk comes back with a new guest_id.
        g.key = 'guest_' .. FtdskSha256.hex(gallery.id .. '/' .. g.email)
        local bound = catalog:getPropertyForPlugin(_PLUGIN, g.key)
        if bound then g.collection = byId[tonumber(bound)] or byName[bound] end
    end
    local status = catalog:withWriteAccessDo(t('selections_undo'), function()
        for _, g in ipairs(guests) do
            if g.collection then
                g.collection:removeAllPhotos()
            elseif #g.photos > 0 then
                local name
                g.collection, name = createCollection(t, catalog, table.concat({ 'ftdsk', gallery.title, g.email }, ' · '))
                -- The id of a new collection is readable only after this gate. Until then it is bound by name, in the same
                -- transaction, so an interruption cannot leave a collection that the next run would not recognise.
                catalog:setPropertyForPlugin(_PLUGIN, g.key, name)
                created[#created + 1] = g
            end
            if #g.photos > 0 then g.collection:addPhotos(g.photos) end
        end
    end, WRITE_TIMEOUT)
    if status ~= 'executed' then LrErrors.throwUserError(t('catalog_busy')) end
    if #created == 0 then return end
    -- The id also survives renaming. If this gate does not open, the binding by name stays and the next run works.
    catalog:withPrivateWriteAccessDo(function()
        for _, g in ipairs(created) do catalog:setPropertyForPlugin(_PLUGIN, g.key, g.collection.localIdentifier) end
    end, WRITE_TIMEOUT)
end

local function report(t, guests)
    local lines = {}
    for _, g in ipairs(guests) do
        lines[#lines + 1] = t(g.submitted and 'selections_submitted' or 'selections_guest', g.email, #g.photos)
        if g.collection then lines[#lines + 1] = t('selections_collection', g.collection:getName()) end
        if #g.missing > 0 then
            lines[#lines + 1] = t('selections_missing', #g.missing, table.concat(g.missing, '\n'))
        end
    end
    local f = LrView.osFactory()
    LrDialogs.presentModalDialog({
        title = t('selections_title'),
        cancelVerb = '< exclude >',
        contents = f:scrolled_view {
            width = 450, height = 250,
            f:static_text { title = table.concat(lines, '\n\n'), width_in_chars = 45, height_in_lines = -1 },
        },
    })
end

function M.run()
    LrFunctionContext.postAsyncTaskWithContext('ftdsk guest selections', function(context)
        LrDialogs.attachErrorDialogToFunctionContext(context)
        local catalog = LrApplication.activeCatalog()
        local galleries = publishedGalleries(catalog)
        -- The language is a setting of the publish service; without one, of the settings saved last.
        local t = FtdskStrings.of(galleries[1] and galleries[1].settings or LrPrefs.prefsForPlugin())
        if #galleries == 0 then
            LrDialogs.message(t('selections_title'), t('selections_no_gallery'), 'info')
            return
        end
        local gallery = chooseGallery(t, context, catalog, galleries)
        if not gallery then return end
        t = FtdskStrings.of(gallery.settings)
        local progress = LrProgressScope({ title = t('selections_progress'), functionContext = context })
        local res, err = FtdskTransport.clientFromSettings(gallery.settings, true):selections(gallery.id)
        if not res then LrErrors.throwUserError(t('selections_failed', FtdskStrings.reason(t, err))) end
        if #res.selections == 0 then
            LrDialogs.message(t('selections_title'), t('selections_no_guests'), 'info')
            return
        end
        local guests = matchPhotos(catalog, galleries, gallery, res.selections)
        if progress:isCanceled() then return end
        saveCollections(t, catalog, gallery, guests)
        progress:done()
        report(t, guests)
    end)
end

return M
