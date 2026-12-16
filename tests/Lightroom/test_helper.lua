-- Minimal Lua 5.1 / LuaJIT / Lua 5.4 unit test helper for ftdsk Lightroom plugin.
package.path = 'integrations/lightroom/ftdsk.lrplugin/?.lua;' .. package.path

local M = {}

local function formatVal(v)
    if type(v) == 'string' then return string.format('%q', v) end
    return tostring(v)
end

function M.assertEqual(actual, expected, msg)
    if actual ~= expected then
        error((msg or 'assertEqual failed') .. ': expected ' .. formatVal(expected) .. ', got ' .. formatVal(actual), 2)
    end
end

function M.assertTrue(cond, msg)
    if not cond then
        error(msg or 'assertTrue failed', 2)
    end
end

function M.assertNil(val, msg)
    if val ~= nil then
        error((msg or 'assertNil failed') .. ': got ' .. formatVal(val), 2)
    end
end

function M.assertNotNil(val, msg)
    if val == nil then
        error(msg or 'assertNotNil failed', 2)
    end
end

function M.assertContains(haystack, needle, msg)
    if type(haystack) ~= 'string' or not haystack:find(needle, 1, true) then
        error((msg or 'assertContains failed') .. ': ' .. formatVal(needle) .. ' not in ' .. formatVal(haystack), 2)
    end
end

function M.assertNotContains(haystack, needle, msg)
    if type(haystack) == 'string' and haystack:find(needle, 1, true) then
        error((msg or 'assertNotContains failed') .. ': unexpected ' .. formatVal(needle) .. ' in ' .. formatVal(haystack), 2)
    end
end

function M.runSuite(name, tests)
    local passed, failed = 0, 0
    for _, item in ipairs(tests) do
        local ok, err = pcall(item.fn)
        if ok then
            passed = passed + 1
        else
            failed = failed + 1
            io.stderr:write(string.format('FAIL [%s] %s: %s\n', name, item.name, tostring(err)))
        end
    end
    io.write(string.format('Suite %s: %d passed, %d failed\n', name, passed, failed))
    return passed, failed
end

return M
