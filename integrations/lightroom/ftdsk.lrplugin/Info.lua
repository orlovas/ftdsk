return {
    LrSdkVersion = 6.0,
    LrSdkMinimumVersion = 6.0,
    LrToolkitIdentifier = 'sk.ftd.lightroom',
    LrPluginName = 'ftdsk',
    LrPluginInfoUrl = 'https://ftd.sk',
    LrInitPlugin = 'FtdskInit.lua',
    LrForceInitPlugin = true,
    LrExportServiceProvider = {
        title = 'ftdsk',
        file = 'FtdskServiceProvider.lua',
    },
    VERSION = { major = 0, minor = 1, revision = 0, build = 1 },
}
