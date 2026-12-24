package.path = 'tests/Lightroom/?.lua;' .. package.path

local suites = {
    'tests/Lightroom/json_test.lua',
    'tests/Lightroom/sha256_test.lua',
    'tests/Lightroom/api_test.lua',
    'tests/Lightroom/transport_test.lua',
    'tests/Lightroom/service_provider_test.lua',
    'tests/Lightroom/selections_test.lua',
    'tests/Lightroom/strings_test.lua',
}

local totalPassed, totalFailed = 0, 0
for _, path in ipairs(suites) do
    local p, f = assert(loadfile(path))()
    totalPassed = totalPassed + p
    totalFailed = totalFailed + f
end

io.write(string.format('Total: %d passed, %d failed\n', totalPassed, totalFailed))
if totalFailed > 0 then
    os.exit(1)
end
