-- Lightroom Classic Publish Service provider for ftdsk (collections & depth-1 collection sets).
local LrApplication, LrDialogs, LrErrors, LrFileUtils, LrPrefs, LrTasks, LrView =
    import('LrApplication'), import('LrDialogs'), import('LrErrors'), import('LrFileUtils'), import('LrPrefs'), import('LrTasks'), import('LrView')
local FtdskApi, FtdskTransport = require('FtdskApi'), require('FtdskTransport')

local function leafName(path) return tostring(path):match('[^/\\]+$') or 'photo.jpg' end
local function formatMb(bytes) return string.format('%.1f MB', (tonumber(bytes) or 0) / 1048576) end
local function saveConfig(propertyTable)
    local url = FtdskTransport.resolveUrl(propertyTable.serverUrl)
    if propertyTable._token ~= nil then FtdskTransport.storeToken(url, propertyTable._token) end
    local prefs = LrPrefs.prefsForPlugin()
    prefs.serverUrl, prefs.language = url, propertyTable.language or 'en'
end

local function parseRemoteId(remoteId)
    if type(remoteId) ~= 'string' or remoteId == '' then return nil, nil end
    local alb, sec = remoteId:match('^([^/]+)/(.+)$')
    if alb then return alb, sec end
    return remoteId, nil
end
local function setRemoteOnCatalog(target, remoteId, remoteUrl)
    LrApplication.activeCatalog():withWriteAccessDo('Update ftdsk link', function()
        target:setRemoteId(remoteId)
        if remoteUrl and target.setRemoteUrl then target:setRemoteUrl(remoteUrl) end
    end)
end
local function clientFromSettings(settings, mustThrow)
    local s = settings or {}
    local url = FtdskTransport.resolveUrl(s.serverUrl)
    local tok = (type(s._token) == 'string' and s._token ~= '') and s._token or FtdskTransport.retrieveToken(url)
    if not tok then
        if mustThrow then LrErrors.throwUserError('Missing ftdsk API token. Open Publish Service settings and enter your token.') end
        return nil
    end
    return FtdskTransport.makeClient(url, tok, s.language), url
end

local provider = {
    supportsIncrementalPublish = 'only',
    supportsCustomSortOrder = true,
    hideSections = { 'exportLocation', 'postProcessing' },
    allowFileFormats = { 'JPEG' },
    allowColorSpaces = { 'sRGB' },
    canExportVideo = false,
    exportPresetFields = {
        { key = 'serverUrl', default = 'https://ftd.sk' }, { key = 'language', default = 'en' },
        { key = 'LR_format', default = 'JPEG' }, { key = 'LR_jpeg_quality', default = 0.92 },
        { key = 'LR_export_colorSpace', default = 'sRGB' }, { key = 'LR_size_doConstrain', default = false },
        { key = 'LR_removeLocationMetadata', default = true },
    },
}

function provider.startDialog(propertyTable)
    propertyTable._token = FtdskTransport.retrieveToken(propertyTable.serverUrl) or ''
    propertyTable._status = ''
end
function provider.endDialog(propertyTable)
    saveConfig(propertyTable); propertyTable._token = nil; propertyTable._status = nil
end
function provider.getCollectionBehaviorInfo()
    return { defaultCollectionName = 'Gallery', defaultCollectionCanBeDeleted = true, canAddCollection = true, maxCollectionSetDepth = 1 }
end

function provider.sectionsForTopOfDialog(f, propertyTable)
    local bind = LrView.bind
    return { {
        title = 'ftdsk Account',
        synopsis = bind('serverUrl'),
        f:row { f:static_text { title = 'Server URL:', width = LrView.share('ftdsk_lbl') }, f:edit_field { value = bind('serverUrl'), fill_horizontal = 1, immediate = true } },
        f:row { f:static_text { title = 'API Token:', width = LrView.share('ftdsk_lbl') }, f:password_field { value = bind('_token'), fill_horizontal = 1, immediate = true } },
        f:row {
            f:static_text { title = 'Language:', width = LrView.share('ftdsk_lbl') },
            f:popup_menu { value = bind('language'), items = { { title = 'English', value = 'en' }, { title = 'Lietuviu', value = 'lt' } } },
            f:push_button {
                title = 'Test Connection',
                action = function()
                    saveConfig(propertyTable); propertyTable._status = 'Checking...'
                    LrTasks.startAsyncTask(function()
                        local tok = FtdskTransport.retrieveToken(propertyTable.serverUrl)
                        if not tok then propertyTable._status = 'Enter an API token first.'; return end
                        local me, err = FtdskTransport.makeClient(propertyTable.serverUrl, tok, propertyTable.language):me()
                        if not me then propertyTable._status = 'Error: ' .. tostring(err and err.message or 'failed'); return end
                        local vStatus, vMsg = FtdskTransport.versionNote(me.plugin)
                        local plan = me.plus_active and 'ftdsk+ active' or 'ftdsk+ inactive (upload blocked)'
                        propertyTable._status = string.format('%s | %s | max %s%s',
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
    local client = clientFromSettings(settings, true)
    saveConfig(settings)
    local me, meErr = client:me()
    if not me then LrErrors.throwUserError('Could not connect to ftdsk: ' .. tostring(meErr and meErr.message or 'unknown error')) end
    local vStatus, vMsg = FtdskTransport.versionNote(me.plugin)
    if vStatus == 'blocked' then LrErrors.throwUserError(vMsg) end
    if not me.plus_active then LrErrors.throwUserError('Uploading through the Lightroom plugin requires an active ftdsk+ plan.') end
    local collection = exportContext.publishedCollection
    local parent = collection and collection:getParent() or nil
    local albumId, sectionName, namePrefix = nil, nil, ''
    if parent then
        local secErr
        sectionName, secErr = FtdskApi.validateSectionName(collection:getName())
        if not sectionName then LrErrors.throwUserError(secErr) end
        albumId = parseRemoteId(parent:getRemoteId())
        local albumUrl = parent.getRemoteUrl and parent:getRemoteUrl() or nil
        if not albumId then
            local album, albErr = client:createAlbum(parent:getName())
            if not album then LrErrors.throwUserError('Could not create ftdsk gallery: ' .. tostring(albErr and albErr.message or 'unknown error')) end
            albumId, albumUrl = album.id, album.url
            setRemoteOnCatalog(parent, albumId, albumUrl)
        end
        local secRes, sErr = client:createSection(albumId, sectionName)
        if not secRes then LrErrors.throwUserError('Could not create ftdsk section: ' .. tostring(sErr and sErr.message or 'unknown error')) end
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
            local album, albErr = client:createAlbum(collection and collection:getName() or 'Gallery')
            if not album then LrErrors.throwUserError('Could not create ftdsk gallery: ' .. tostring(albErr and albErr.message or 'unknown error')) end
            albumId = album.id
            exportContext.exportSession:recordRemoteCollectionId(albumId)
            if album.url then exportContext.exportSession:recordRemoteCollectionUrl(album.url) end
        end
    end

    local limit, skipped = tonumber(me.file_limit_bytes), {}
    for _, rendition in exportContext:renditions({ stopIfCanceled = true }) do
        local rendered, pathOrMsg = rendition:waitForRender()
        if not rendered then
            rendition:uploadFailed(tostring(pathOrMsg or 'Render failed'))
        else
            local name, size = leafName(pathOrMsg), FtdskTransport.fileSize(pathOrMsg)
            if limit and size > limit then
                LrFileUtils.delete(pathOrMsg)
                skipped[#skipped + 1] = string.format('%s (%s)', name, formatMb(size))
                rendition:uploadFailed('Skipped: exceeds file limit (' .. formatMb(limit) .. ')')
            else
                local res, upErr = client:uploadPhoto(albumId, {
                    name = namePrefix .. name, size = size, path = pathOrMsg, replace_photo_id = rendition.publishedPhotoId,
                })
                LrFileUtils.delete(pathOrMsg)
                if res and res.photo_id then rendition:recordPublishedPhotoId(res.photo_id)
                else rendition:uploadFailed(tostring(upErr and upErr.message or 'Upload failed')) end
            end
        end
    end

    if #skipped > 0 then
        LrDialogs.message('ftdsk: Some files were skipped',
            string.format('Skipped %d file(s) over the %s limit:\n%s', #skipped, formatMb(limit), table.concat(skipped, '\n')), 'warning')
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
    local client = clientFromSettings(publishSettings, true)
    if not oldSection then
        local res, err = client:renameAlbum(albumId, info.name)
        if not res then LrErrors.throwUserError('Could not rename ftdsk gallery: ' .. tostring(err and err.message or 'unknown error')) end
    else
        local newSection, secErr = FtdskApi.validateSectionName(info.name)
        if not newSection then LrErrors.throwUserError(secErr) end
        if newSection == oldSection then return end
        local res, err = client:renameSection(albumId, oldSection, newSection)
        if not res then LrErrors.throwUserError('Could not rename ftdsk section: ' .. tostring(err and err.message or 'unknown error')) end
        if target then setRemoteOnCatalog(target, albumId .. '/' .. newSection) end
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
    local client = clientFromSettings(publishSettings, true)
    for _, photoId in ipairs(arrayOfPhotoIds or {}) do
        local res, err = client:deletePhoto(albumId, photoId)
        if res or (err and err.status == 404) then deletedCallback(photoId)
        else LrErrors.throwUserError('Could not move photo to ftdsk trash: ' .. tostring(err and err.message or 'unknown error')) end
    end
end

function provider.deletePublishedCollection() end

return provider
