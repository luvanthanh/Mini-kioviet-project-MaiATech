param(
    [Parameter(Mandatory=$true)][string]$Username,
    [Parameter(Mandatory=$true)][string]$Password,
    [string]$SiteUrl = 'http://localhost/mini-kiotviet-project'
)
$ErrorActionPreference = 'Stop'
Add-Type -AssemblyName System.Net.Http
$handler = New-Object System.Net.Http.HttpClientHandler
$handler.AllowAutoRedirect = $false
$handler.CookieContainer = New-Object System.Net.CookieContainer
$client = New-Object System.Net.Http.HttpClient($handler)
function Assert-Check($condition, $message) {
    if (!$condition) { throw $message }
    Write-Output ('PASS ' + $message)
}
function Form-Content($values) {
    $fields = New-Object 'System.Collections.Generic.Dictionary[string,string]'
    foreach ($key in $values.Keys) { $fields.Add($key, [string]$values[$key]) }
    return New-Object System.Net.Http.FormUrlEncodedContent($fields)
}
try {
    $loginUrl = $SiteUrl + '/wp-login.php'
    $null = $client.GetAsync($loginUrl).GetAwaiter().GetResult()
    $login = $client.PostAsync($loginUrl, (Form-Content @{log=$Username;pwd=$Password;testcookie='1'})).GetAwaiter().GetResult()
    Assert-Check ([int]$login.StatusCode -eq 302) 'Login accepted'
    # Retain all server-issued cookie paths, including duplicate names on wp-admin and plugins.
    foreach ($header in $login.Headers.GetValues('Set-Cookie')) {
        $cookie = [regex]::Match($header, '^([^=]+)=([^;]*);.*?path=([^;]+)')
        if ($cookie.Success) {
            $handler.CookieContainer.Add((New-Object System.Net.Cookie($cookie.Groups[1].Value,$cookie.Groups[2].Value,$cookie.Groups[3].Value,([uri]$SiteUrl).Host)))
        }
    }
    Assert-Check ($login.Headers.Location.ToString().EndsWith('admin.php?page=mkv-dashboard')) 'Login opens Mini KiotViet Dashboard'
    $routes = @('edit-tags.php?taxonomy=mkv_category&post_type=mkv_product','edit.php?post_type=mkv_product&orderby=mkv_sale_price&order=asc','admin.php?page=mkv-dashboard','admin.php?page=mkv-customers','admin.php?page=mkv-inventory','admin.php?page=mkv-orders','admin.php?page=mkv-reports','admin.php?page=mkv-settings','admin.php?page=mkv-notifications')
    foreach ($route in $routes) {
        $response = $client.GetAsync($SiteUrl + '/wp-admin/' + $route).GetAwaiter().GetResult()
        $html = $response.Content.ReadAsStringAsync().GetAwaiter().GetResult()
        Assert-Check ([int]$response.StatusCode -eq 200 -and $html -notmatch 'Fatal error|critical error on this website|Warning:|Notice:') ('Page responds without PHP errors: ' + $route)
        if ($route.StartsWith('edit-tags')) {
            Assert-Check ($html -match 'wp-has-current-submenu[^>]*id="toplevel_page_mkv-dashboard"') 'Category keeps parent menu open'
            Assert-Check ($html -match '<li class="[^"]*current[^"]*"><a href=''edit-tags.php\?taxonomy=mkv_category[^'']*''[^>]*>Danh') 'Category submenu is selected'
        }
        if ($route.StartsWith('edit.php')) { $productsHtml = $html }
        if ($route.Contains('mkv-orders')) { $ordersHtml = $html }
        if ($route.Contains('mkv-reports')) { Assert-Check ($html.Contains('reports.js') -and $html.Contains('window.mkvReport=')) 'Report renderer and data are present' }
        if ($route.Contains('mkv-settings')) { Assert-Check ($html.Contains('media-views')) 'Settings loads Media library' }
    }
    $exportMatch = [regex]::Match($productsHtml, 'href="([^"]*admin-post.php\?action=mkv_export_products[^"]*)"')
    Assert-Check $exportMatch.Success 'Product export link is available'
    $exportUrl = [System.Net.WebUtility]::HtmlDecode($exportMatch.Groups[1].Value)
    $csv = $client.GetAsync($exportUrl).GetAwaiter().GetResult()
    $bytes = $csv.Content.ReadAsByteArrayAsync().GetAwaiter().GetResult()
    Assert-Check ([int]$csv.StatusCode -eq 200 -and $csv.Content.Headers.ContentType.MediaType -eq 'text/csv' -and $bytes[0] -eq 239 -and $bytes[1] -eq 187 -and $bytes[2] -eq 191) 'CSV downloads with UTF-8 BOM and no stray output'
    $nonce = [regex]::Match($ordersHtml, 'name="_mkv_nonce" value="([^"]+)"').Groups[1].Value
    Assert-Check ($nonce.Length -gt 0) 'Order form has a CSRF nonce'
    $postUrl = $SiteUrl + '/wp-admin/admin.php?page=mkv-orders'
    $invalid = $client.PostAsync($postUrl, (Form-Content @{mkv_action='create';_mkv_nonce='invalid'})).GetAwaiter().GetResult()
    Assert-Check ([int]$invalid.StatusCode -eq 403) 'Invalid nonce is rejected'
    $post = $client.PostAsync($postUrl, (Form-Content @{mkv_action='create';_mkv_nonce=$nonce;warehouse='999999999'})).GetAwaiter().GetResult()
    Assert-Check ([int]$post.StatusCode -eq 303) 'Order POST redirects after validation'
    $noticeUrl = $post.Headers.Location.ToString()
    $noticeResponse = $client.GetAsync($noticeUrl).GetAwaiter().GetResult()
    $noticeHtml = $noticeResponse.Content.ReadAsStringAsync().GetAwaiter().GetResult()
    Assert-Check ($noticeHtml.Contains('notice-error')) 'Validation message survives redirect'
    $reload = $client.GetAsync($noticeUrl).GetAwaiter().GetResult()
    $reloadHtml = $reload.Content.ReadAsStringAsync().GetAwaiter().GetResult()
    Assert-Check (!$reloadHtml.Contains('notice-error')) 'Flash message is consumed and reload remains a GET'
    Write-Output 'ALL HTTP CHECKS PASSED'
} finally {
    $client.Dispose()
    $Password = $null
}
