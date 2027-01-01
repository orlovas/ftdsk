-- Lightroom Classic Publish Service provider for ftdsk (collections & depth-1 collection sets).
local LrApplication, LrDialogs, LrErrors, LrFileUtils, LrPrefs, LrTasks, LrView =
    import('LrApplication'), import('LrDialogs'), import('LrErrors'), import('LrFileUtils'), import('LrPrefs'), import('LrTasks'), import('LrView')
local FtdskApi, FtdskStrings, FtdskTransport = require('FtdskApi'), require('FtdskStrings'), require('FtdskTransport')
local parseRemoteId, clientFromSettings, textsOf = FtdskApi.parseRemoteId, FtdskTransport.clientFromSettings, FtdskStrings.of

local function leafName(path) return tostring(path):match('[^/\\]+$') or 'photo.jpg' end
local function formatMb(bytes) return string.format('%.1f MB', (tonumber(bytes) or 0) / 1048576) end
local observers = setmetatable({}, { __mode = 'k' })
local testSeq = setmetatable({}, { __mode = 'k' })

local function validateDialogUrl(propertyTable)
    if propertyTable.serverUrl == nil then
        return FtdskTransport.validatedUrl(nil, propertyTable.language)
    end
    return FtdskApi.validateServerUrl(propertyTable.serverUrl, propertyTable.language)
end

local function setInvalidUrl(propertyTable, urlErr)
    propertyTable._token = ''
    propertyTable._tokenUrl = ''
    propertyTable._status = urlErr
    propertyTable.LR_cantExportBecause = urlErr
end

local function isCurrentTest(propertyTable, reqId, reqKey)
    if testSeq[propertyTable] ~= reqId then return false end
    local curUrl = validateDialogUrl(propertyTable)
    return curUrl ~= nil and FtdskTransport.tokenKey(curUrl) == reqKey
end

local function detachObservers(propertyTable)
    local fn = observers[propertyTable]
    if not fn then return end
    observers[propertyTable] = nil
    if type(propertyTable.removeObserver) == 'function' then
        propertyTable:removeObserver('serverUrl', fn)
        propertyTable:removeObserver('language', fn)
    end
end

local function syncUrlState(propertyTable, key)
    testSeq[propertyTable] = (testSeq[propertyTable] or 0) + 1
    local validUrl, urlErr = validateDialogUrl(propertyTable)
    if not validUrl then
        setInvalidUrl(propertyTable, urlErr)
        return
    end
    propertyTable.LR_cantExportBecause = nil
    local newKey = FtdskTransport.tokenKey(validUrl)
    if propertyTable._tokenUrl ~= newKey then
        propertyTable._token = FtdskTransport.retrieveToken(validUrl) or ''
        propertyTable._tokenUrl = newKey
        propertyTable._status = ''
    elseif key == 'serverUrl' and propertyTable._status ~= '' then
        propertyTable._status = ''
    end
end

local function saveConfig(propertyTable)
    local url = validateDialogUrl(propertyTable)
    if not url then return nil end
    local key = FtdskTransport.tokenKey(url)
    if propertyTable._tokenUrl ~= nil and propertyTable._tokenUrl ~= key then
        propertyTable._token = FtdskTransport.retrieveToken(url) or ''
        propertyTable._tokenUrl = key
    elseif propertyTable._token ~= nil then
        FtdskTransport.storeToken(url, propertyTable._token)
        propertyTable._tokenUrl = key
    end
    local prefs = LrPrefs.prefsForPlugin()
    prefs.serverUrl, prefs.language = url, propertyTable.language or 'en'
    return url
end

local function setRemoteOnCatalog(t, target, remoteId, remoteUrl)
    LrApplication.activeCatalog():withWriteAccessDo(t('undo_link'), function()
        target:setRemoteId(remoteId)
        if remoteUrl and target.setRemoteUrl then target:setRemoteUrl(remoteUrl) end
    end)
end

local provider = {
    supportsIncrementalPublish = 'only',
    supportsCustomSortOrder = true,
    hideSections = { 'exportLocation', 'postProcessing' },
    allowFileFormats = { 'JPEG' },
    allowColorSpaces = { 'sRGB' },
    canExportVideo = false,
    exportPresetFields = {
        { key = 'serverUrl', default = 'https://ftdsk.com' }, { key = 'language', default = 'en' },
        { key = 'LR_format', default = 'JPEG' }, { key = 'LR_jpeg_quality', default = 0.92 },
        { key = 'LR_export_colorSpace', default = 'sRGB' }, { key = 'LR_size_doConstrain', default = false },
        { key = 'LR_removeLocationMetadata', default = true },
    },
}

function provider.startDialog(propertyTable)
    detachObservers(propertyTable)
    testSeq[propertyTable] = (testSeq[propertyTable] or 0) + 1
    local validUrl, urlErr = validateDialogUrl(propertyTable)
    if validUrl then
        propertyTable._token = FtdskTransport.retrieveToken(validUrl) or ''
        propertyTable._tokenUrl = FtdskTransport.tokenKey(validUrl)
        propertyTable._status = ''
        propertyTable.LR_cantExportBecause = nil
    else
        setInvalidUrl(propertyTable, urlErr)
    end
    if type(propertyTable.addObserver) == 'function' then
        local fn = function(tbl, key) syncUrlState(tbl, key) end
        observers[propertyTable] = fn
        propertyTable:addObserver('serverUrl', fn)
        propertyTable:addObserver('language', fn)
    end
end
function provider.endDialog(propertyTable, why)
    detachObservers(propertyTable)
    testSeq[propertyTable] = (testSeq[propertyTable] or 0) + 1
    if why ~= 'cancel' then saveConfig(propertyTable) end
    propertyTable._token = nil
    propertyTable._tokenUrl = nil
    propertyTable._status = nil
    propertyTable.LR_cantExportBecause = nil
end
function provider.getCollectionBehaviorInfo(publishSettings)
    return { defaultCollectionName = textsOf(publishSettings)('default_gallery'), defaultCollectionCanBeDeleted = true, canAddCollection = true, maxCollectionSetDepth = 1 }
end

function provider.sectionsForTopOfDialog(f, propertyTable)
    local bind, t = LrView.bind, textsOf(propertyTable)
    return { {
        title = t('account'),
        synopsis = bind('serverUrl'),
        f:row { f:static_text { title = t('server_url'), width = LrView.share('ftdsk_lbl') }, f:edit_field { value = bind('serverUrl'), fill_horizontal = 1, immediate = true } },
        f:row { f:static_text { title = t('api_token'), width = LrView.share('ftdsk_lbl') }, f:password_field { value = bind('_token'), fill_horizontal = 1, immediate = true } },
        f:row {
            f:static_text { title = t('language'), width = LrView.share('ftdsk_lbl') },
            f:popup_menu { value = bind('language'), items = { { title = 'English', value = 'en' }, { title = 'Lietuvių', value = 'lt' } } },
            f:push_button {
                title = t('test_connection'),
                action = function()
                    -- The language may have been changed since the dialog was opened.
                    local t = textsOf(propertyTable)
                    local reqId = (testSeq[propertyTable] or 0) + 1
                    testSeq[propertyTable] = reqId
                    local url, urlErr = validateDialogUrl(propertyTable)
                    if not url then
                        setInvalidUrl(propertyTable, urlErr)
                        return
                    end
                    local reqKey = FtdskTransport.tokenKey(url)
                    propertyTable.LR_cantExportBecause = nil
                    saveConfig(propertyTable); propertyTable._status = t('checking')
                    LrTasks.startAsyncTask(function()
                        local tok = FtdskTransport.retrieveToken(url)
                        if not tok then
                            if isCurrentTest(propertyTable, reqId, reqKey) then propertyTable._status = t('enter_token') end
                            return
                        end
                        local me, err = FtdskTransport.makeClient(url, tok, propertyTable.language):me()
                        if not isCurrentTest(propertyTable, reqId, reqKey) then return end
                        if not me then propertyTable._status = t('check_failed', FtdskStrings.reason(t, err)); return end
                        local vStatus, vMsg = FtdskTransport.versionNote(me.plugin, propertyTable.language)
                        local plan = t(me.plus_active and 'plus_active' or 'plus_inactive')
                        propertyTable._status = t('check_result',
                            tostring(me.account and me.account.email or ''), plan, formatMb(me.file_limit_bytes),
                            vStatus ~= 'ok' and (' | ' .. vMsg) or '')
                    end)
                end,
            },
        },
        f:row { f:static_text { title = bind('_status'), fill_horizontal = 1, height_in_lines = 2 } },
    } }
end

function provider.processRenderedPhotos(_, exportContext)
    local settings = exportContext.propertyTable
    local client, t = clientFromSettings(settings, true), textsOf(settings)
    saveConfig(settings)
    local me, meErr = client:me()
    if not me then LrErrors.throwUserError(t('connect_failed', FtdskStrings.reason(t, meErr))) end
    local vStatus, vMsg = FtdskTransport.versionNote(me.plugin, settings.language)
    if vStatus == 'blocked' then LrErrors.throwUserError(vMsg) end
    if not me.plus_active then LrErrors.throwUserError(t('plus_required')) end
    local collection = exportContext.publishedCollection
    local parent = collection and collection:getParent() or nil
    local albumId, sectionName, namePrefix = nil, nil, ''
    if parent then
        local secErr
        sectionName, secErr = FtdskApi.validateSectionName(collection:getName(), settings.language)
        if not sectionName then LrErrors.throwUserError(secErr) end
        albumId = parseRemoteId(parent:getRemoteId())
        local albumUrl = parent.getRemoteUrl and parent:getRemoteUrl() or nil
        if not albumId then
            local album, albErr = client:createAlbum(parent:getName())
            if not album then LrErrors.throwUserError(t('create_gallery_failed', FtdskStrings.reason(t, albErr))) end
            albumId, albumUrl = album.id, album.url
            setRemoteOnCatalog(t, parent, albumId, albumUrl)
        end
        local secRes, sErr = client:createSection(albumId, sectionName)
        if not secRes then LrErrors.throwUserError(t('create_section_failed', FtdskStrings.reason(t, sErr))) end
        exportContext.exportSession:recordRemoteCollectionId(albumId .. '/' .. sectionName)
        if albumUrl then exportContext.exportSession:recordRemoteCollectionUrl(albumUrl) end
        if parent.getChildCollections and type(secRes.sections) == 'table' then
            local known, order = {}, {}
            for _, s in ipairs(secRes.sections) do known[s] = true end
            for _, child in ipairs(parent:getChildCollections()) do
                local cname = child:getName()
                if known[cname] then order[#order + 1] = cname; known[cname] = nil end
            end
            if #order > 1 then client:reorderSections(albumId, order) end
        end
        namePrefix = sectionName .. '/'
    else
        albumId = collection and parseRemoteId(collection:getRemoteId()) or nil
        if not albumId then
            local album, albErr = client:createAlbum(collection and collection:getName() or t('default_gallery'))
            if not album then LrErrors.throwUserError(t('create_gallery_failed', FtdskStrings.reason(t, albErr))) end
            albumId = album.id
            exportContext.exportSession:recordRemoteCollectionId(albumId)
            if album.url then exportContext.exportSession:recordRemoteCollectionUrl(album.url) end
        end
    end

    local limit, skipped = tonumber(me.file_limit_bytes), {}
    for _, rendition in exportContext:renditions({ stopIfCanceled = true }) do
        local rendered, pathOrMsg = rendition:waitForRender()
        if not rendered then
            rendition:uploadFailed(tostring(pathOrMsg or t('render_failed')))
        else
            local name, size = leafName(pathOrMsg), FtdskTransport.fileSize(pathOrMsg)
            if limit and size > limit then
                LrFileUtils.delete(pathOrMsg)
                skipped[#skipped + 1] = string.format('%s (%s)', name, formatMb(size))
                rendition:uploadFailed(t('over_limit', formatMb(limit)))
            else
                local res, upErr = client:uploadPhoto(albumId, {
                    name = namePrefix .. name, size = size, path = pathOrMsg, replace_photo_id = rendition.publishedPhotoId,
                })
                LrFileUtils.delete(pathOrMsg)
                if res and res.photo_id then rendition:recordPublishedPhotoId(res.photo_id)
                else rendition:uploadFailed(tostring(upErr and upErr.message or t('upload_failed'))) end
            end
        end
    end

    if #skipped > 0 then
        LrDialogs.message(t('skipped_title'), t('skipped', #skipped, formatMb(limit), table.concat(skipped, '\n')), 'warning')
    end
end

function provider.imposeSortOrderOnPublishedCollection(publishSettings, info, remoteIdSequence)
    local remoteId = info and (info.remoteId or info.remoteCollectionId or (info.publishedCollection and info.publishedCollection:getRemoteId()))
    local albumId = parseRemoteId(remoteId)
    if not albumId or type(remoteIdSequence) ~= 'table' or #remoteIdSequence == 0 then return true end
    local client = clientFromSettings(publishSettings, false)
    if not client then return false end
    local res, err = client:reorderPhotos(albumId, remoteIdSequence)
    if not res and err and err.status == 422 then
        local alb = client:getAlbum(albumId)
        if alb and type(alb.photos) == 'table' then
            local allowed, filtered = {}, {}
            for _, p in ipairs(alb.photos) do
                if p.state ~= 'failed' and p.state ~= 'rejected' then allowed[p.id] = true end
            end
            for _, id in ipairs(remoteIdSequence) do if allowed[id] then filtered[#filtered + 1] = id end end
            if #filtered == 0 then return true end
            res = client:reorderPhotos(albumId, filtered)
        end
    end
    return res ~= nil
end

function provider.renamePublishedCollection(publishSettings, info)
    local target = info and info.publishedCollection
    local remoteId = (info and info.remoteId) or (target and target:getRemoteId())
    local albumId, oldSection = parseRemoteId(remoteId)
    if not albumId then return end
    local client, t = clientFromSettings(publishSettings, true), textsOf(publishSettings)
    if not oldSection then
        local res, err = client:renameAlbum(albumId, info.name)
        if not res then LrErrors.throwUserError(t('rename_gallery_failed', FtdskStrings.reason(t, err))) end
    else
        local newSection, secErr = FtdskApi.validateSectionName(info.name, (publishSettings or {}).language)
        if not newSection then LrErrors.throwUserError(secErr) end
        if newSection == oldSection then return end
        local res, err = client:renameSection(albumId, oldSection, newSection)
        if not res then LrErrors.throwUserError(t('rename_section_failed', FtdskStrings.reason(t, err))) end
        if target then setRemoteOnCatalog(t, target, albumId .. '/' .. newSection) end
    end
end

function provider.deletePhotosFromPublishedCollection(publishSettings, arrayOfPhotoIds, deletedCallback, localCollectionId)
    local collection = localCollectionId and LrApplication.activeCatalog():getPublishedCollectionByLocalIdentifier(localCollectionId) or nil
    local parent = collection and collection:getParent() or nil
    local albumId = parseRemoteId(collection and collection:getRemoteId()) or (parent and parseRemoteId(parent:getRemoteId()))
    if not albumId then
        for _, id in ipairs(arrayOfPhotoIds or {}) do deletedCallback(id) end
        return
    end
    local client, t = clientFromSettings(publishSettings, true), textsOf(publishSettings)
    for _, photoId in ipairs(arrayOfPhotoIds or {}) do
        local res, err = client:deletePhoto(albumId, photoId)
        if res or (err and err.status == 404) then deletedCallback(photoId)
        else LrErrors.throwUserError(t('trash_failed', FtdskStrings.reason(t, err))) end
    end
end

function provider.deletePublishedCollection() end

return provider
