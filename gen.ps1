$rsa = [System.Security.Cryptography.RSA]::Create()
$rsa.KeySize = 4096
$privXml = $rsa.ToXmlString($true)
$pubXml = $rsa.ToXmlString($false)

[System.IO.File]::WriteAllText("C:\Users\Almoxarifado\.gemini\antigravity\brain\360c03b3-f779-49c5-97f1-51d9e37fd048\scratch\rsa_private.xml", $privXml)
[System.IO.File]::WriteAllText("C:\Users\Almoxarifado\.gemini\antigravity\brain\360c03b3-f779-49c5-97f1-51d9e37fd048\scratch\rsa_public.xml", $pubXml)
Write-Host "Chaves XML geradas com sucesso."
