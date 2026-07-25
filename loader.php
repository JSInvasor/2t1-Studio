<?php
header('Content-Type: text/plain');
header('Cache-Control: no-cache, no-store, must-revalidate');

$ua = $_SERVER['HTTP_USER_AGENT'] ?? '';
$blocked = ['Mozilla','Chrome','Safari','Edge','Firefox','Opera','Trident','curl','wget','Postman'];
foreach ($blocked as $b) {
    if (stripos($ua, $b) !== false) {
        die('return function()end');
    }
}

function rvar() { return '_' . bin2hex(random_bytes(3)); }
$v = [];
for ($i = 0; $i < 15; $i++) $v[$i] = rvar();

echo <<<LUA
return function({$v[0]})
    if not {$v[0]} or type({$v[0]}) ~= "string" or #({$v[0]}) < 10 then return end

    local {$v[1]} = {}
    local _c = clonefunction
    {$v[1]}.p = _c(print)
    {$v[1]}.w = _c(warn)
    {$v[1]}.ts = _c(tostring)
    {$v[1]}.ty = _c(type)
    {$v[1]}.pc = _c(pcall)
    {$v[1]}.sl = _c(string.len)
    {$v[1]}.sf = _c(string.format)
    {$v[1]}.hg = clonefunction(game.HttpGet)

    local {$v[2]} = getgenv()
    local H = game:GetService("HttpService")
    local P = game:GetService("Players").LocalPlayer

    -- HWID
    local {$v[3]}
    {$v[1]}.pc(function() {$v[3]} = game:GetService("RbxAnalyticsService"):GetClientId() end)
    if not {$v[3]} or {$v[3]} == "" then {$v[1]}.pc(function() if gethwid then {$v[3]} = gethwid() end end) end
    if not {$v[3]} or {$v[3]} == "" then {$v[3]} = tostring(P.UserId) end

    -- REPORT
    local function {$v[4]}(reason)
        {$v[1]}.pc(function()
            {$v[1]}.hg(game, "https://2t1.online/api/v2/report.php?type=" .. H:UrlEncode(reason) .. "&hwid=" .. H:UrlEncode({$v[3]}) .. "&user=" .. H:UrlEncode(P.Name))
        end)
    end

    -- ANTI-TAMPER
    {$v[2]}.print = newcclosure(function()
        {$v[4]}("print_attempt")
    end)

    {$v[2]}.warn = newcclosure(function()
        {$v[4]}("warn_attempt")
    end)

    local {$v[5]} = {$v[1]}.ts
    {$v[2]}.tostring = newcclosure(function({$v[6]})
        if {$v[1]}.ty({$v[6]}) == "function" then
            return "function: 0x" .. {$v[1]}.sf("%x", math.random(0x100000, 0xFFFFFF))
        end
        if {$v[1]}.ty({$v[6]}) == "string" and {$v[1]}.sl({$v[6]}) > 300 then
            return "[Protected]"
        end
        return {$v[5]}({$v[6]})
    end)

    if {$v[2]}.setclipboard then
        {$v[2]}.setclipboard = newcclosure(function()
            {$v[4]}("clipboard_attempt")
        end)
    end
    if {$v[2]}.toclipboard then
        {$v[2]}.toclipboard = newcclosure(function()
            {$v[4]}("clipboard_attempt")
        end)
    end

    local {$v[7]} = {$v[2]}.writefile
    if {$v[7]} then
        {$v[2]}.writefile = newcclosure(function(f, d)
            if {$v[1]}.ty(d) == "string" and {$v[1]}.sl(d) > 500 then
                {$v[4]}("writefile_large")
                return
            end
            local ext = {$v[1]}.ty(f) == "string" and (f):sub(-4) or ""
            if ext == ".lua" or ext == ".txt" then
                {$v[4]}("writefile_script")
                return
            end
            return {$v[7]}(f, d)
        end)
    end

    local {$v[8]} = {"hookfunction","hookfunc","replaceclosure","detour_function"}
    for _, n in next, {$v[8]} do
        if {$v[2]}[n] then
            {$v[2]}[n] = newcclosure(function()
                {$v[4]}("hook_attempt")
                return newcclosure(function() end)
            end)
        end
    end

    if {$v[2]}.getgc then
        local {$v[9]} = {$v[2]}.getgc
        {$v[2]}.getgc = newcclosure(function(a)
            local r = {$v[9]}(a)
            local f = {}
            for _, x in next, r do
                if {$v[1]}.ty(x) ~= "function" then f[#f+1] = x end
            end
            return f
        end)
    end

    local {$v[10]} = {"decompile","disassemble","getscriptbytecode","getscripthash","getscriptclosure","dumpstring","saveinstance"}
    for _, n in next, {$v[10]} do
        if {$v[2]}[n] then
            {$v[2]}[n] = newcclosure(function()
                {$v[4]}("decompile_attempt")
                return "-- Protected by Epsilon"
            end)
        end
    end

    if {$v[2]}.getconnections then {$v[2]}.getconnections = newcclosure(function() return {} end) end

    -- AUTH
    local {$v[11]} = "https://2t1.online/api.php?key=" .. H:UrlEncode({$v[0]}) .. "&hwid=" .. H:UrlEncode({$v[3]}) .. "&rid=" .. P.UserId .. "&rname=" .. H:UrlEncode(P.Name)
    local _ok, _res = {$v[1]}.pc(function() return {$v[1]}.hg(game, {$v[11]}) end)
    if not _ok or not _res or _res:find("error") then return end

    local _fn = loadstring(_res)
    _res = nil
    if _fn then _fn() end
end
LUA;
