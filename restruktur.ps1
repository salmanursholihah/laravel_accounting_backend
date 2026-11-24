param([switch]$Apply)
$root=(Get-Location).Path; $mods="$root\app\Modules"
$utf8=New-Object Text.UTF8Encoding $false
$items=@(); $routes=@()

foreach($f in Get-ChildItem $mods -Recurse -Filter *.php){
  $rel=$f.FullName.Substring($mods.Length+1); $p=$rel -split '\\'
  $mod=$p[0]; $name=$f.BaseName; $text=[IO.File]::ReadAllText($f.FullName)
  if($text -notmatch '(?m)^namespace\s+([^;]+);'){
    if($name -like 'routes*'){
      $suffix = if($name -eq 'routes'){''}else{'_'+($name -replace '^routes_','')}
      $routes += [pscustomobject]@{From="app\Modules\$rel"; To="routes\$($mod.ToLower())$(if($p.Count -gt 2){'_'+($p[1..($p.Count-2)] -join '_').ToLower()})$suffix.php"}
    } else { Write-Warning "dilewati (tanpa namespace): $rel" }
    continue
  }
  $oldNs=$Matches[1].Trim()
  $sub = if($p.Count -gt 2){ $p[1..($p.Count-2)] -join '\' } else { '' }
  if($name -like '*ServiceProvider'){$dir='Providers'}
  elseif($name -like '*Controller'){$dir="Http\Controllers\$mod"}
  elseif($rel -match '\\Http\\Requests\\'){$dir="Http\Requests\$mod"}
  elseif($rel -match '\\Http\\Middleware\\'){$dir='Http\Middleware'}
  elseif($name -like '*Exception' -or $name -like '*Missing'){$dir='Exceptions'}
  elseif($rel -match '\\Listeners\\'){$dir='Listeners'}
  elseif($rel -match '\\Models\\' -or $text -match 'extends\s+(Model|Authenticatable|Pivot)\b'){$dir="Models\$mod"}
  else{$dir = if($sub){"Services\$mod\$sub"}else{"Services\$mod"}}
  $items += [pscustomobject]@{
    From="app\Modules\$rel"; To="app\$dir\$name.php"; Name=$name
    OldNs=$oldNs; OldFq="$oldNs\$name"; NewNs="App\$dir"; NewFq="App\$dir\$name"
  }
}

$dups = $items | Group-Object To | Where-Object Count -gt 1
if($dups){ $dups | ForEach-Object { Write-Error "TARGET BENTROK: $($_.Name)" }; exit 1 }

$items + $routes | ForEach-Object { "{0}  ->  {1}" -f $_.From,$_.To }
"`n$($items.Count) kelas, $($routes.Count) berkas route."
if(-not $Apply){ "DRY-RUN. Jalankan dengan -Apply untuk mengeksekusi."; exit 0 }

foreach($i in $items + $routes){
  New-Item -ItemType Directory -Force (Split-Path "$root\$($i.To)") | Out-Null
  git mv "$root\$($i.From)" "$root\$($i.To)"
}

$byOldNs = $items | Group-Object OldNs -AsHashTable -AsString
$sorted  = $items | Sort-Object { $_.OldFq.Length } -Descending
$moved   = @{}; $items | ForEach-Object { $moved["$root\$($_.To)"]=$_ }

$files = 'app','routes','config','database','tests','bootstrap' |
  ForEach-Object { if(Test-Path $_){ Get-ChildItem $_ -Recurse -Filter *.php } }
foreach($f in $files){
  $t=[IO.File]::ReadAllText($f.FullName); $orig=$t
  $me=$moved[$f.FullName]
  if($me){ $t=$t -replace "(?m)^namespace\s+$([regex]::Escape($me.OldNs))\s*;","namespace $($me.NewNs);" }
  foreach($i in $sorted){
    $t=[regex]::Replace($t,[regex]::Escape($i.OldFq)+'(?![\w])',$i.NewFq.Replace('$','$$'))
  }
  if($me){
    $uses=@()
    foreach($s in $byOldNs[$me.OldNs]){
      if($s.Name -eq $me.Name -or $s.NewNs -eq $me.NewNs){continue}
      if($t -match "\b$($s.Name)\b" -and $t -notmatch "(?m)^use\s+[^;]*\\$($s.Name)\s*;"){ $uses+="use $($s.NewFq);" }
    }
    if($uses){ $t=$t -replace "(?m)^(namespace\s+[^;]+;)","`$1`n`n$($uses -join "`n")" }
  }
  if($t -ne $orig){ [IO.File]::WriteAllText($f.FullName,$t,$utf8) }
}
"SELESAI. Lanjut ke langkah 4."