<?php
require __DIR__.'/manage_helpers.php';
manage_require_admin('clamav-ex4100');
$app=dirname(__DIR__); $data=dirname($app).'/_clamav-ex4100';
$action=$_GET['action']??'status';
function roots(): array {
    $out=[];
    foreach (glob('/shares/*')?:[] as $p) {
        $r=realpath($p);
        if ($r && is_dir($r) && preg_match('~^/mnt/HD/HD_[a-d]2/[^/]+(?:/.*)?$~D',$r) && !preg_match('~/(?:Nas_Prog|\.systemfile|\.[^/]+)(?:/|$)~',$r)) $out[]=$r;
    }
    return array_values(array_unique($out));
}
function folder_ok(string $p): bool {
    if (preg_match('/[\x00-\x1f\x7f]/',$p)) return false;
    $r=realpath($p); if (!$r || !is_dir($r)) return false;
    foreach (roots() as $root) if ($r===$root || strpos($r,$root.'/')===0) return true;
    return false;
}
function settings_read(string $data): array {
    $s=json_decode(@file_get_contents($data.'/config/ui.json')?:'{}',true);
    return ['before'=>!empty($s['before']),'exclude'=>(string)($s['exclude']??''),'types'=>(string)($s['types']??'')];
}
if ($action==='status') {
    $db=$data.'/db'; $vers=[];$last=0;
    foreach (['main.cvd','main.cld','daily.cvd','daily.cld','bytecode.cvd','bytecode.cld'] as $name) {
        $p=$db.'/'.$name;
        if(!is_file($p))continue;
        $h=explode(':',@file_get_contents($p,false,null,0,512)?:'');
        if(($h[0]??'')==='ClamAV-VDB'){$vers[]=$name.' #'.($h[2]??'?');$last=max($last,filemtime($p));}
    }
    $busy=is_dir($data.'/job.lock');
    manage_json(['busy'=>$busy,'has_report'=>is_file($data.'/logs/last-scan.log'),'status'=>trim(@file_get_contents($data.'/logs/status')?:'Bereit'),'date'=>$last?date('d.m.Y H:i:s',$last):'Nicht aktualisiert','database'=>implode(' · ',$vers)]);
}
if ($action==='folders') {
    $p=(string)($_GET['path']??'');$out=roots();
    if($p!==''){
        if(!folder_ok($p))manage_fail(400,'Ordner nicht zulässig');
        $out=[$p];foreach(glob($p.'/*',GLOB_ONLYDIR)?:[] as $x)if(!is_link($x)&&folder_ok($x))$out[]=$x;
    }
    manage_json(['folders'=>array_slice($out,0,500)]);
}
if($action==='report') {
    $p=$data.'/logs/last-scan.log';$fp=@fopen($p,'rb');$report='Kein Bericht vorhanden.';
    if($fp){$size=fstat($fp)['size'];fseek($fp,max(0,$size-65536));$report=stream_get_contents($fp);fclose($fp);}
    manage_json(['report'=>$report]);
}
if($action==='settings' && $_SERVER['REQUEST_METHOD']==='GET')manage_json(settings_read($data));
manage_require_action('clamav-ex4100');
if($action==='settings'){
    $exclude=(string)($_POST['exclude']??'');$types=(string)($_POST['types']??'');
    if(($exclude!=='' && !folder_ok($exclude)) || strlen($exclude)>2048 || strlen($types)>256 || !preg_match('~^[a-zA-Z0-9, ._-]*$~D',$types))manage_fail(400,'Ungültige Einstellungen');
    $s=['before'=>($_POST['before']??'')==='1','exclude'=>$exclude,'types'=>$types];
    if(!manage_write_file($data.'/config/ui.json',json_encode($s)))manage_fail(500,'Speichern fehlgeschlagen');
    manage_json();
}
if($action==='cancel'){
    if(!is_dir($data.'/job.lock'))manage_fail(409,'Kein laufender Auftrag');
    if(!manage_write_file($data.'/job.lock/cancel','1'))manage_fail(500,'Abbruch nicht möglich');
    manage_json();
}
if(!in_array($action,['scan','update'],true))manage_fail(400,'Unbekannte Aktion');
if(!@mkdir($data.'/job.lock',0700))manage_fail(409,'Ein Auftrag läuft bereits oder Sperre nicht verfügbar');
$args=[$action];
if($action==='scan'){
    $mode=(string)($_POST['mode']??'');$path=(string)($_POST['path']??'');
    $targets=$mode==='full'?roots():($mode==='system'?['/etc','/usr/bin','/usr/sbin','/bin','/sbin']:($mode==='folder'&&folder_ok($path)?[realpath($path)]:[]));
    if(!$targets){rmdir($data.'/job.lock');manage_fail(400,'Kein zulässiger Scanordner');}
    $s=settings_read($data);
    $args=array_merge($args,[($_POST['before']??'')==='1'?'1':'0',$s['exclude'],$s['types']],$targets);
}
$cmd='/bin/sh '.escapeshellarg($app.'/scan-job.sh').' '.implode(' ',array_map('escapeshellarg',$args));
exec($cmd.' </dev/null >/dev/null 2>&1 &');
manage_json();
