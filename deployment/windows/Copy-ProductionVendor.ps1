function Copy-ProductionVendor([string]$Source,[string]$Destination) {
    # Build/test staging only. Hard links avoid duplicating thousands of immutable vendor files.
    # Never run Composer or edit vendor files in a stage created by this helper.
    if (-not ('CureBuildHardLink' -as [type])) {
        Add-Type -TypeDefinition @'
using System;
using System.Runtime.InteropServices;
public static class CureBuildHardLink {
    [DllImport("kernel32.dll", CharSet=CharSet.Unicode, SetLastError=true)]
    public static extern bool CreateHardLink(string fileName, string existingName, IntPtr reserved);
}
'@
    }
    $Source=[IO.Path]::GetFullPath($Source).TrimEnd('\')
    $Destination=[IO.Path]::GetFullPath($Destination).TrimEnd('\')
    [IO.Directory]::CreateDirectory($Destination) | Out-Null
    foreach ($dir in [IO.Directory]::EnumerateDirectories($Source,'*',[IO.SearchOption]::AllDirectories)) {
        [IO.Directory]::CreateDirectory((Join-Path $Destination $dir.Substring($Source.Length+1))) | Out-Null
    }
    foreach ($file in [IO.Directory]::EnumerateFiles($Source,'*',[IO.SearchOption]::AllDirectories)) {
        $target=Join-Path $Destination $file.Substring($Source.Length+1)
        if (-not [CureBuildHardLink]::CreateHardLink($target,$file,[IntPtr]::Zero)) { [IO.File]::Copy($file,$target,$false) }
    }
}
