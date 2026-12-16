-- Lightroom Classic Publish Service provider for ftdsk (collections = galleries without sections).
local LrDialogs, LrErrors, LrFileUtils, LrPrefs, LrTasks, LrView =
    import('LrDialogs'), import('LrErrors'), import('LrFileUtils'), import('LrPrefs'), import('LrTasks'), import('LrView')
local FtdskTransport = require('FtdskTransport')

local function leafName(path) return tostring(path):match('[^/\\]+$') or 'photo.jpg' end
local function formatMb(bytes) return string.format('%.1f MB', (tonumber(bytes) or 0) / 1048576) end
local function saveConfig(propertyTable)
    local url = FtdskTransport.resolveUrl(propertyTable.serverUrl)
    if propertyTable._token ~= nil then FtdskTransport.storeToken(url, propertyTable._token) end
    local prefs = LrPrefs.prefsForPlugin()
    prefs.serverUrl, prefs.language = url, propertyTable.language or 'en'
end

local provider = {
    supportsIncrementalPublish = 'only',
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
    return { defaultCollectionName = 'Gallery', defaultCollectionCanBeDeleted = true, canAddCollection = true, maxCollectionSetDepth = 0 }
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
    local url = FtdskTransport.resolveUrl(settings.serverUrl)
    local token = (type(settings._token) == 'string' and settings._token ~= '') and settings._token or FtdskTransport.retrieveToken(url)
    if not token then LrErrors.throwUserError('Missing ftdsk API token. Open Publish Service settings and enter your token.') end
    saveConfig(settings)
    local client = FtdskTransport.makeClient(url, token, settings.language)
    local me, meErr = client:me()
    if not me then LrErrors.throwUserError('Could not connect to ftdsk: ' .. tostring(meErr and meErr.message or 'unknown error')) end
    local vStatus, vMsg = FtdskTransport.versionNote(me.plugin)
    if vStatus == 'blocked' then LrErrors.throwUserError(vMsg) end
    if not me.plus_active then LrErrors.throwUserError('Uploading through the Lightroom plugin requires an active ftdsk+ plan.') end
    local collection = exportContext.publishedCollection
    local albumId = collection and collection:getRemoteId() or nil
    if not albumId then
        local album, albErr = client:createAlbum(collection and collection:getName() or 'Gallery')
        if not album then LrErrors.throwUserError('Could not create ftdsk gallery: ' .. tostring(albErr and albErr.message or 'unknown error')) end
        albumId = album.id
        exportContext.exportSession:recordRemoteCollectionId(albumId)
        if album.url then exportContext.exportSession:recordRemoteCollectionUrl(album.url) end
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
                local res, upErr = client:uploadPhoto(albumId, { name = name, size = size, path = pathOrMsg, replace_photo_id = rendition.publishedPhotoId })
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

return provider
