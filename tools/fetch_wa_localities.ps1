# Regenerate includes/data/wa_locality_names.php from SLIP LGATE-234 (layer 16).
$url = "https://public-services.slip.wa.gov.au/public/rest/services/SLIP_Public_Services/Boundaries/MapServer/16/query?where=1%3D1&outFields=name&returnGeometry=false&f=json&resultRecordCount=10000&orderByFields=name"
$json = curl.exe -s -A "SandgroperDate/1.0" --connect-timeout 30 --max-time 120 $url | ConvertFrom-Json
$list = @($json.features | ForEach-Object { $_.attributes.name.Trim() } | Where-Object { $_ } | Sort-Object)
$out = Join-Path $PSScriptRoot "..\includes\data\wa_locality_names.php"
$sb = New-Object System.Text.StringBuilder
[void]$sb.AppendLine("<?php")
[void]$sb.AppendLine("declare(strict_types=1);")
[void]$sb.AppendLine("")
[void]$sb.AppendLine("// WA gazetted localities from SLIP Boundaries LGATE-234 (layer 16).")
[void]$sb.AppendLine("// Source: https://public-services.slip.wa.gov.au/public/rest/services/SLIP_Public_Services/Boundaries/MapServer/16")
[void]$sb.AppendLine("// Regenerate: php tools/fetch_wa_localities.php (or tools/fetch_wa_localities.ps1)")
[void]$sb.AppendLine("return [")
foreach ($n in $list) {
  $escaped = $n -replace "'", "\'"
  [void]$sb.AppendLine("    '$escaped',")
}
[void]$sb.AppendLine("];")
[System.IO.File]::WriteAllText($out, $sb.ToString())
Write-Output "Wrote $($list.Count) localities to $out"
