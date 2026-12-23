-- Guest selections from ftdsk as ordinary Lightroom collections, one per guest (L5; matching rules: docs/api.md).
local LrApplication, LrBinding, LrDialogs, LrErrors, LrFunctionContext, LrProgressScope, LrStringUtils, LrTasks, LrView =
    import('LrApplication'), import('LrBinding'), import('LrDialogs'), import('LrErrors'), import('LrFunctionContext'),
    import('LrProgressScope'), import('LrStringUtils'), import('LrTasks'), import('LrView')
local FtdskApi, FtdskSha256, FtdskTransport = require('FtdskApi'), require('FtdskSha256'), require('FtdskTransport')

local M = {}
local WRITE_TIMEOUT, MAX_NAMESAKES = { timeout = 30 }, 99

-- Galleries published from this catalog. `members` holds local ids, to recognise the one the photographer is looking at.
local function publishedGalleries(catalog)
    local list = {}
    for _, service in ipairs(catalog:getPublishServices(_PLUGIN.id)) do
        local settings = service:getPublishSettings()
        local function add(source, collections)
            local albumId = FtdskApi.parseRemoteId(source:getRemoteId())
            if not albumId then return end
            local members = { [source.localIdentifier] = true }
            for _, c in ipairs(collections) do members[c.localIdentifier] = true end
            list[#list + 1] = { id = albumId, title = source:getName(), settings = settings, collections = collections, members = members }
        end
        for _, c in ipairs(service:getChildCollections()) do add(c, { c }) end
        for _, set in ipairs(service:getChildCollectionSets()) do add(set, set:getChildCollections()) end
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

local function chooseGallery(context, catalog, galleries)
    local props, items, f = LrBinding.makePropertyTable(context), {}, LrView.osFactory()
    props.index = activeIndex(catalog, galleries)
    for i, g in ipairs(galleries) do items[i] = { title = g.title, value = i } end
    local answer = LrDialogs.presentModalDialog({
        title = 'ftdsk: Guest Selections',
        actionVerb = 'Get Selections',
        contents = f:column {
            bind_to_object = props,
            f:popup_menu { value = LrView.bind('index'), items = items, width_in_chars = 40 },
            f:static_text { title = 'Every guest gets a collection of their own. Getting the selections again replaces its photos.',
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

local function matchPhotos(catalog, gallery, selections)
    local published, wanted, guests = {}, {}, {}
    for _, c in ipairs(gallery.collections) do
        for _, p in ipairs(c:getPublishedPhotos()) do
            local id = p:getRemoteId()
            if id then published[id] = p:getPhoto() end
        end
    end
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

local function requireWritten(status)
    if status ~= 'executed' then LrErrors.throwUserError('Lightroom is busy with another task. Try again in a moment.') end
end

-- A collection with the same name that is not bound to this guest is the photographer's or another gallery's: never reuse it.
local function createCollection(catalog, name)
    for n = 1, MAX_NAMESAKES do
        local collection = catalog:createCollection(n == 1 and name or string.format('%s (%d)', name, n), nil, false)
        if collection then return collection end
    end
    LrErrors.throwUserError('Could not create the collection "' .. name .. '".')
end

local function saveCollections(catalog, gallery, guests)
    local created = {}
    for _, g in ipairs(guests) do
        -- Bound to gallery and email: a guest removed on ftdsk comes back with a new guest_id.
        g.key = 'guest_' .. FtdskSha256.hex(gallery.id .. '/' .. g.email)
        local localId = tonumber(catalog:getPropertyForPlugin(_PLUGIN, g.key))
        g.collection = localId and catalog:getCollectionByLocalIdentifier(localId) or nil
    end
    requireWritten(catalog:withWriteAccessDo('ftdsk guest selections', function()
        for _, g in ipairs(guests) do
            if g.collection then
                g.collection:removeAllPhotos()
            elseif #g.photos > 0 then
                g.collection = createCollection(catalog, table.concat({ 'ftdsk', gallery.title, g.email }, ' · '))
                created[#created + 1] = g
            end
            if #g.photos > 0 then g.collection:addPhotos(g.photos) end
        end
    end, WRITE_TIMEOUT))
    if #created == 0 then return end
    -- A new collection has no localIdentifier until the gate above returns.
    requireWritten(catalog:withPrivateWriteAccessDo(function()
        for _, g in ipairs(created) do catalog:setPropertyForPlugin(_PLUGIN, g.key, g.collection.localIdentifier) end
    end, WRITE_TIMEOUT))
end

local function report(gallery, guests)
    local lines = {}
    for _, g in ipairs(guests) do
        lines[#lines + 1] = string.format('%s: %d photo(s)%s', g.email, #g.photos, g.submitted and ', submitted' or '')
        if #g.missing > 0 then
            lines[#lines + 1] = string.format('Not found in this catalog, or several photos share the name (%d):\n%s',
                #g.missing, table.concat(g.missing, '\n'))
        end
    end
    local f = LrView.osFactory()
    LrDialogs.presentModalDialog({
        title = 'ftdsk: Guest Selections',
        cancelVerb = '< exclude >',
        contents = f:column {
            f:static_text { title = string.format('Look for "ftdsk · %s" in the Collections panel.', gallery.title), width_in_chars = 50, height_in_lines = -1 },
            f:scrolled_view { width = 450, height = 250, f:static_text { title = table.concat(lines, '\n\n'), width_in_chars = 45, height_in_lines = -1 } },
        },
    })
end

function M.run()
    LrFunctionContext.postAsyncTaskWithContext('ftdsk guest selections', function(context)
        LrDialogs.attachErrorDialogToFunctionContext(context)
        local catalog = LrApplication.activeCatalog()
        local galleries = publishedGalleries(catalog)
        if #galleries == 0 then
            LrDialogs.message('ftdsk: Guest Selections', 'Publish a gallery to ftdsk from this catalog first.', 'info')
            return
        end
        local gallery = chooseGallery(context, catalog, galleries)
        if not gallery then return end
        local progress = LrProgressScope({ title = 'ftdsk: getting guest selections', functionContext = context })
        local res, err = FtdskTransport.clientFromSettings(gallery.settings, true):selections(gallery.id)
        if not res then LrErrors.throwUserError('Could not get guest selections: ' .. tostring(err and err.message or 'unknown error')) end
        if #res.selections == 0 then
            LrDialogs.message('ftdsk: Guest Selections', 'No guest of this gallery has a list yet.', 'info')
            return
        end
        local guests = matchPhotos(catalog, gallery, res.selections)
        if progress:isCanceled() then return end
        saveCollections(catalog, gallery, guests)
        progress:done()
        report(gallery, guests)
    end)
end

return M
