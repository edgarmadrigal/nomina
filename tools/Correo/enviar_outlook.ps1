# Manda un correo con el Outlook de esta computadora (la cuenta de la sesión; no usa contraseñas).
# Lo usa RespaldoModel::enviarCorreoOutlook (alerta de respaldos).
#   -Para        destinatarios separados por ;
#   -Asunto      en base64 (UTF-8), para que los acentos lleguen bien desde PHP
#   -ArchivoHtml archivo con el cuerpo en HTML (UTF-8)
# Outlook necesita la sesión del usuario abierta: la tarea programada corre "solo si el usuario inició sesión".
param([string]$Para, [string]$Asunto, [string]$ArchivoHtml)
$ErrorActionPreference = 'Stop'
try {
    $asuntoTxt = [Text.Encoding]::UTF8.GetString([Convert]::FromBase64String($Asunto))
    $cuerpo = [IO.File]::ReadAllText($ArchivoHtml, [Text.Encoding]::UTF8)
    $ol = New-Object -ComObject Outlook.Application
    $m = $ol.CreateItem(0)
    $m.To = $Para
    $m.Subject = $asuntoTxt
    $m.HTMLBody = $cuerpo
    $m.Send()
    try { $ol.Session.SendAndReceive($false) } catch { }
    'OK'
} catch {
    'ERROR: ' + $_.Exception.Message
    exit 1
}
