local T = require('test_helper')
local Mock = require('sdk_mock')
local Json = require('FtdskJson')

local function makeCollection(name, remoteId, parent, children)
    local col = {
        _name = name, _remoteId = remoteId, _remoteUrl = nil,
        getName = function(self) return self._name end,
        getRemoteId = function(self) return self._remoteId end,
        setRemoteId = function(self, id) self._remoteId = id end,
        getRemoteUrl = function(self) return self._remoteUrl end,
        setRemoteUrl = function(self, u) self._remoteUrl = u end,
        getParent = function() return parent end,
        getChildCollections = function() return children or {} end,
    }
    return col
end

local function makeExportContext(opts)
    local recordedAlbumId, recordedAlbumUrl, recordedPhotos, failedPhotos = nil, nil, {}, {}
    local renditions = {}
    for _, item in ipairs(opts.photos) do
        renditions[#renditions + 1] = {
            publishedPhotoId = item.publishedPhotoId,
            waitForRender = function() return true, item.path end,
            recordPublishedPhotoId = function(_, id) recordedPhotos[#recordedPhotos + 1] = { path = item.path, id = id } end,
            uploadFailed = function(_, msg) failedPhotos[#failedPhotos + 1] = { path = item.path, msg = msg } end,
        }
    end
    local ctx = {
        propertyTable = opts.settings or { serverUrl = 'http://localhost:8000', language = 'en' },
        publishedCollection = opts.collection,
        exportSession = {
            recordRemoteCollectionId = function(_, id) recordedAlbumId = id end,
            recordRemoteCollectionUrl = function(_, url) recordedAlbumUrl = url end,
        },
        renditions = function()
            local i = 0
            return function()
                i = i + 1
                if renditions[i] then return i, renditions[i] end
            end
        end,
    }
    return ctx, function() return { albumId = recordedAlbumId, albumUrl = recordedAlbumUrl, recorded = recordedPhotos, failed = failedPhotos } end
end

local tests = {
    {
        name = 'exposes JPEG 92, sRGB, full size, strip GPS defaults and clears transient token on endDialog',
        fn = function()
            Mock.setup()
            local Provider = require('FtdskServiceProvider')
            local Transport = require('FtdskTransport')
            local defaults = {}
            for _, f in ipairs(Provider.exportPresetFields) do defaults[f.key] = f.default end
            T.assertEqual(defaults.LR_format, 'JPEG')
            T.assertEqual(defaults.LR_jpeg_quality, 0.92)
            T.assertEqual(defaults.LR_export_colorSpace, 'sRGB')
            T.assertEqual(defaults.LR_size_doConstrain, false)
            T.assertEqual(defaults.LR_removeLocationMetadata, true)
            T.assertNil(defaults._token)
            T.assertEqual(Provider.getCollectionBehaviorInfo().maxCollectionSetDepth, 1)
            T.assertEqual(Provider.supportsCustomSortOrder, true)

            local props = { serverUrl = 'https://ftd.sk', language = 'en', _token = 'tok-ui-secret' }
            Provider.endDialog(props)
            T.assertNil(props._token)
            T.assertEqual(Transport.retrieveToken('https://ftd.sk'), 'tok-ui-secret')
            Provider.startDialog(props)
            T.assertEqual(props._token, 'tok-ui-secret')
        end,
    },
    {
        name = 'creates album, skips oversized files while publishing others, and reports skipped list',
        fn = function()
            local uploadIdx = 0
            local state = Mock.setup({
                files = { ['/tmp/ok.jpg'] = 'small', ['/tmp/big.jpg'] = string.rep('x', 50) },
                onRequest = function(method, url, _, body)
                    if method == 'GET' and url:match('/me$') then
                        return Json.encode({ plus_active = true, file_limit_bytes = 20, plugin = { minimum_version = '0.1.0', latest_version = '0.1.0' } }), { status = 200 }
                    end
                    if method == 'POST' and url:match('/albums$') then
                        return Json.encode({ id = 'alb-1', title = 'Wedding', url = 'https://ftd.sk/g/1' }), { status = 201 }
                    end
                    if method == 'POST' and url:match('/uploads$') then
                        uploadIdx = uploadIdx + 1
                        return Json.encode({ photo_id = 'ph-' .. uploadIdx, name = 'ok.jpg', state = 'uploading', upload = { url = 'https://s3/u', headers = {} } }), { status = 201 }
                    end
                    if method == 'PUT' then return '', { status = 200 } end
                    if method == 'POST' and url:match('/complete$') then
                        return Json.encode({ photo_id = 'ph-1', name = 'ok.jpg', state = 'processing' }), { status = 200 }
                    end
                end,
            })
            local Provider = require('FtdskServiceProvider')
            require('FtdskTransport').storeToken('http://localhost:8000', 'tok-pub')
            local ctx, results = makeExportContext({
                collection = makeCollection('Wedding', nil),
                photos = { { path = '/tmp/big.jpg' }, { path = '/tmp/ok.jpg' } },
            })
            Provider.processRenderedPhotos(nil, ctx)
            local r = results()
            T.assertEqual(r.albumId, 'alb-1')
            T.assertEqual(r.albumUrl, 'https://ftd.sk/g/1')
            T.assertEqual(#r.failed, 1)
            T.assertEqual(r.failed[1].path, '/tmp/big.jpg')
            T.assertEqual(#r.recorded, 1)
            T.assertEqual(r.recorded[1].id, 'ph-1')
            T.assertEqual(#state.deleted, 2)
            T.assertEqual(#state.dialogs, 1)
        end,
    },
    {
        name = 'republishes existing photo via replace_photo_id and saves new photo_id',
        fn = function()
            Mock.setup({
                files = { ['/tmp/edit.jpg'] = 'edited-bytes' },
                onRequest = function(method, url, _, body)
                    if method == 'GET' and url:match('/me$') then
                        return Json.encode({ plus_active = true, file_limit_bytes = 26214400, plugin = { minimum_version = '0.1.0', latest_version = '0.1.0' } }), { status = 200 }
                    end
                    if method == 'POST' and url:match('/uploads$') then
                        local req = Json.decode(body)
                        T.assertEqual(req.replace_photo_id, '01OLD')
                        T.assertNotNil(req.sha256)
                        return Json.encode({ photo_id = '01NEW', name = 'edit.jpg', state = 'uploading', upload = { url = 'https://s3/e', headers = {} } }), { status = 201 }
                    end
                    if method == 'PUT' then return '', { status = 200 } end
                    if method == 'POST' and url:match('/complete$') then
                        return Json.encode({ photo_id = '01NEW', name = 'edit.jpg', state = 'processing' }), { status = 200 }
                    end
                end,
            })
            local Provider = require('FtdskServiceProvider')
            require('FtdskTransport').storeToken('http://localhost:8000', 'tok-repub')
            local ctx, results = makeExportContext({
                collection = makeCollection('Wedding', 'alb-existing'),
                photos = { { path = '/tmp/edit.jpg', publishedPhotoId = '01OLD' } },
            })
            Provider.processRenderedPhotos(nil, ctx)
            local r = results()
            T.assertNil(r.albumId)
            T.assertEqual(#r.recorded, 1)
            T.assertEqual(r.recorded[1].id, '01NEW')
        end,
    },
    {
        name = 'blocks publish when plugin version < minimum_version or plus_active is false',
        fn = function()
            local plus = false
            local minVer = '0.1.0'
            Mock.setup({
                onRequest = function()
                    return Json.encode({ plus_active = plus, file_limit_bytes = 26214400, plugin = { minimum_version = minVer, latest_version = minVer } }), { status = 200 }
                end,
            })
            local Provider = require('FtdskServiceProvider')
            require('FtdskTransport').storeToken('http://localhost:8000', 'tok-blk')
            local ctx = makeExportContext({ collection = makeCollection('Wedding', nil), photos = {} })
            local ok1, err1 = pcall(Provider.processRenderedPhotos, nil, ctx)
            T.assertEqual(ok1, false)
            T.assertEqual(tostring(err1):find('USER_ERROR:.*ftdsk%+') ~= nil, true)
            plus, minVer = true, '0.9.0'
            local ok2, err2 = pcall(Provider.processRenderedPhotos, nil, ctx)
            T.assertEqual(ok2, false)
            T.assertEqual(tostring(err2):find('USER_ERROR:.*Update required') ~= nil, true)
        end,
    },
    {
        name = 'publishes depth-1 collection set as gallery + sections and syncs known section order',
        fn = function()
            local parentSet = makeCollection('Wedding 2026', nil, nil)
            local secA = makeCollection('Morning', nil, parentSet)
            local secB = makeCollection('Evening', nil, parentSet)
            local secUnpub = makeCollection('Draft', nil, parentSet)
            parentSet.getChildCollections = function() return { secB, secA, secUnpub } end
            local seenPaths, orderedSections = {}, nil
            local state = Mock.setup({
                files = { ['/tmp/m.jpg'] = 'morning-bytes' },
                onRequest = function(method, url, _, body)
                    seenPaths[#seenPaths + 1] = method .. ' ' .. url
                    if method == 'GET' and url:match('/me$') then
                        return Json.encode({ plus_active = true, file_limit_bytes = 26214400, plugin = { minimum_version = '0.1.0', latest_version = '0.1.0' } }), { status = 200 }
                    end
                    if method == 'POST' and url:match('/albums$') then
                        T.assertEqual(Json.decode(body).title, 'Wedding 2026')
                        return Json.encode({ id = 'alb-set', title = 'Wedding 2026', url = 'https://ftd.sk/g/set' }), { status = 201 }
                    end
                    if method == 'POST' and url:match('/sections$') then
                        T.assertEqual(Json.decode(body).name, 'Morning')
                        return Json.encode({ sections = { 'Evening', 'Morning' } }), { status = 201 }
                    end
                    if method == 'PUT' and url:match('/sections/order$') then
                        orderedSections = Json.decode(body).names
                        return Json.encode({ sections = orderedSections }), { status = 200 }
                    end
                    if method == 'POST' and url:match('/uploads$') then
                        T.assertEqual(Json.decode(body).name, 'Morning/m.jpg')
                        return Json.encode({ photo_id = 'ph-m1', name = 'Morning/m.jpg', state = 'ready', upload = Json.NULL }), { status = 200 }
                    end
                end,
            })
            local Provider = require('FtdskServiceProvider')
            require('FtdskTransport').storeToken('http://localhost:8000', 'tok-sec')
            local ctx, results = makeExportContext({ collection = secA, photos = { { path = '/tmp/m.jpg' } } })
            Provider.processRenderedPhotos(nil, ctx)
            local r = results()
            T.assertEqual(parentSet:getRemoteId(), 'alb-set')
            T.assertEqual(parentSet:getRemoteUrl(), 'https://ftd.sk/g/set')
            T.assertEqual(state.writeAccessCalls, 1)
            T.assertEqual(r.albumId, 'alb-set/Morning')
            T.assertEqual(r.albumUrl, 'https://ftd.sk/g/set')
            T.assertEqual(#orderedSections, 2)
            T.assertEqual(orderedSections[1], 'Evening')
            T.assertEqual(orderedSections[2], 'Morning')
        end,
    },
    {
        name = 'imposes custom sort order and filters failed/rejected photos on 422',
        fn = function()
            local orderBodies = {}
            Mock.setup({
                onRequest = function(method, url, _, body)
                    if method == 'PUT' and url:match('/albums/alb1/order$') then
                        local ids = Json.decode(body).photo_ids
                        orderBodies[#orderBodies + 1] = ids
                        if #orderBodies == 1 then return '{"error":"invalid_request"}', { status = 422 } end
                        return Json.encode({ photo_ids = ids }), { status = 200 }
                    end
                    if method == 'GET' and url:match('/albums/alb1$') then
                        return Json.encode({ id = 'alb1', photos = {
                            { id = '01A', state = 'ready' }, { id = '01BAD', state = 'failed' }, { id = '01B', state = 'processing' },
                        } }), { status = 200 }
                    end
                end,
            })
            local Provider = require('FtdskServiceProvider')
            require('FtdskTransport').storeToken('http://localhost:8000', 'tok-ord')
            local ok = Provider.imposeSortOrderOnPublishedCollection({ serverUrl = 'http://localhost:8000' }, { remoteId = 'alb1/Morning' }, { '01B', '01BAD', '01A' })
            T.assertEqual(ok, true)
            T.assertEqual(#orderBodies, 2)
            T.assertEqual(#orderBodies[2], 2)
            T.assertEqual(orderBodies[2][1], '01B')
            T.assertEqual(orderBodies[2][2], '01A')
        end,
    },
    {
        name = 'renames gallery and section, trashes removed photos, and deletePublishedCollection is a no-op',
        fn = function()
            local parentSet = makeCollection('Old Gal', 'alb1', nil)
            local secCol = makeCollection('Old Sec', 'alb1/Old Sec', parentSet)
            local ops = {}
            local state = Mock.setup({
                collectionsByLocalId = { [77] = secCol },
                onRequest = function(method, url, _, body)
                    local payload = body and body ~= '' and Json.decode(body) or nil
                    ops[#ops + 1] = { method = method, url = url, body = payload }
                    if method == 'DELETE' and url:match('/01GONE$') then return '{"error":"not_found"}', { status = 404 } end
                    if method == 'DELETE' then return '{"deleted":true}', { status = 200 } end
                    return '{}', { status = 200 }
                end,
            })
            local Provider = require('FtdskServiceProvider')
            require('FtdskTransport').storeToken('http://localhost:8000', 'tok-rn')
            local pubSettings = { serverUrl = 'http://localhost:8000' }
            Provider.renamePublishedCollection(pubSettings, { name = 'New Gal', remoteId = 'alb1', publishedCollection = parentSet })
            Provider.renamePublishedCollection(pubSettings, { name = 'New Sec', remoteId = 'alb1/Old Sec', publishedCollection = secCol })
            T.assertEqual(secCol:getRemoteId(), 'alb1/New Sec')

            local acked = {}
            Provider.deletePhotosFromPublishedCollection(pubSettings, { '01DEL', '01GONE' }, function(id) acked[#acked + 1] = id end, 77)
            T.assertEqual(#acked, 2)
            T.assertEqual(acked[1], '01DEL')
            T.assertEqual(acked[2], '01GONE')

            local beforeCount = #state.httpCalls
            Provider.deletePublishedCollection(pubSettings, { remoteId = 'alb1/New Sec' })
            T.assertEqual(#state.httpCalls, beforeCount)
            T.assertEqual(ops[1].method, 'PATCH')
            T.assertEqual(ops[1].body.title, 'New Gal')
            T.assertEqual(ops[2].method, 'PATCH')
            T.assertEqual(ops[2].body.from, 'Old Sec')
            T.assertEqual(ops[2].body.to, 'New Sec')
        end,
    },
}

return T.runSuite('FtdskServiceProvider', tests)
