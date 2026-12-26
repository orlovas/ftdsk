return {
    LrSdkVersion = 6.0,
    LrSdkMinimumVersion = 6.0,
    LrToolkitIdentifier = 'sk.ftd.lightroom',
    LrPluginName = 'ftdsk',
    LrPluginInfoUrl = 'https://ftdsk.com',
    LrInitPlugin = 'FtdskInit.lua',
    LrForceInitPlugin = true,
    LrExportServiceProvider = {
        title = 'ftdsk',
        file = 'FtdskServiceProvider.lua',
    },
    LrLibraryMenuItems = {
        { title = 'Get Guest Selections...', file = 'FtdskSelectionsMenu.lua' },
    },
    VERSION = { major = 0, minor = 1, revision = 3, build = 1 },
}
