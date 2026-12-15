<?php
require __DIR__.'/manage_helpers.php';
manage_require_admin('clamav-ex4100');
header('Content-Type: text/html; charset=utf-8');
header('Cache-Control: no-store');
?>
<div id="clamav-ex4100-manage">
<style>
/* Independent reconstruction measured from the user's 873 x 854 WD 1.44 screenshot.
   All rules are scoped: the WD dashboard's own rules must not change this layout. */
#clamav-ex4100-manage{font:normal 12px/16px Arial,Helvetica,sans-serif;color:#40535d;background:#fafafa;padding:12px 20px 24px;max-width:808px;width:100%;box-sizing:border-box;text-align:left;white-space:normal}
#clamav-ex4100-manage *{box-sizing:border-box}
#clamav-ex4100-manage h2,#clamav-ex4100-manage h3{font:normal 18px/22px Arial,Helvetica,sans-serif;letter-spacing:normal;color:#40535d;border:0;padding:0;text-transform:none}
#clamav-ex4100-manage h2{display:flex;align-items:center;gap:16px;margin:0 0 33px;height:32px}
#clamav-ex4100-manage h3{margin:0 0 14px}
#clamav-ex4100-manage section{margin:0;padding:23px 0;border:0;border-top:1px solid #c7c7c7}
#clamav-ex4100-manage section:first-of-type{border:0;padding-top:0}
#clamav-ex4100-manage section.scan{min-height:173px}
#clamav-ex4100-manage section.schedule{min-height:111px}
#clamav-ex4100-manage section.quarantine{min-height:152px}
#clamav-ex4100-manage section.database{min-height:189px}
#clamav-ex4100-manage section.settings{padding-bottom:0}
#clamav-ex4100-manage button{appearance:none;display:inline-flex;align-items:center;justify-content:center;vertical-align:middle;white-space:nowrap;font:normal 11px/14px Arial,Helvetica,sans-serif;color:#40535d;background:linear-gradient(#fff 0%,#ededed 45%,#d4d4d4 100%);border:1px solid #c5c5c5;box-shadow:inset 0 1px 0 #fff;border-radius:0;height:28px;min-height:0;padding:0 15px;cursor:pointer;margin:0;text-decoration:none;text-transform:none}
#clamav-ex4100-manage button:hover:not(:disabled){filter:brightness(.97)}
#clamav-ex4100-manage button.active{background:linear-gradient(#0ba4f0,#007fca);color:#fff;border-color:#0078b0;box-shadow:inset 0 1px 0 #3fbcf6}
#clamav-ex4100-manage button:disabled{opacity:.34;cursor:default}
#clamav-ex4100-manage .tabs{display:flex;gap:2px;flex-wrap:wrap}
#clamav-ex4100-manage .tabs button:nth-child(1){width:136px}
#clamav-ex4100-manage .tabs button:nth-child(2){width:128px}
#clamav-ex4100-manage .tabs button:nth-child(3){width:109px}
#clamav-ex4100-manage p.description{font:normal 12px/16px Arial,Helvetica,sans-serif;margin:27px 0 14px}
#clamav-ex4100-manage .row{display:flex;align-items:center;gap:8px;min-height:28px;flex-wrap:wrap;margin:0}
#clamav-ex4100-manage .row+.row{margin-top:13px}
#clamav-ex4100-manage .row .label{flex:0 0 127px;color:#7a898f;font:normal 12px/15px Arial,Helvetica,sans-serif;margin:0}
#clamav-ex4100-manage .quarantine h3,#clamav-ex4100-manage .database h3{margin-bottom:11px}
#clamav-ex4100-manage .database .row+.row{margin-top:10px}
#clamav-ex4100-manage input,#clamav-ex4100-manage select{font:normal 11px/16px Arial,Helvetica,sans-serif;border:1px solid #ccc;padding:4px 7px;max-width:100%;background:#eee;color:#40535d;border-radius:0;height:27px;margin:0}
#clamav-ex4100-manage .quarantine input{width:172px}
#clamav-ex4100-manage .toggle{width:102px;height:28px;padding:0;display:inline-flex;overflow:hidden}
#clamav-ex4100-manage .toggle span{width:50%;height:100%;display:flex;align-items:center;justify-content:center}
#clamav-ex4100-manage .toggle .on{background:linear-gradient(#08a4ef,#0084cc);color:#fff}
#clamav-ex4100-manage .toggle .grip{color:#aaa;letter-spacing:2px;text-shadow:1px 0 #fff}
#clamav-ex4100-manage .toggle[aria-pressed=false] .on{order:2;background:#ddd;color:#40535d}
#clamav-ex4100-manage .toggle[aria-pressed=false] .grip{order:1}
#clamav-ex4100-manage .details{margin-top:12px;padding:10px;border:1px solid #ccc;background:#fff}
#clamav-ex4100-manage .details p{margin:0 0 8px}
#clamav-ex4100-manage .details select{display:block;width:100%;height:auto;min-height:110px;margin-bottom:10px;background:white}
#clamav-ex4100-manage pre{font:12px/16px monospace;white-space:pre-wrap;overflow-wrap:anywhere;max-height:250px;overflow:auto;background:white;padding:8px}
#clamav-ex4100-manage .feedback{margin-top:8px;white-space:normal;overflow-wrap:anywhere}
#clamav-ex4100-manage .mg-ok{color:#367442}
#clamav-ex4100-manage .mg-bad{color:#a42e2e}
#clamav-ex4100-manage [hidden]{display:none!important}
</style>
<h2><img src="/apps/clamav-ex4100/logo.svg" width="32" height="32" alt="">Anti-Virus Essentials</h2>
<section class="scan"><h3>Jetzt prüfen</h3>
<div class="tabs"><button data-mode="full" class="active">Vollständige Prüfung</button><button data-mode="folder">Ordnerüberprüfung</button><button data-mode="system">Systemprüfung</button></div>
<p class="description" data-c="description">Überprüfen Sie Ihr My Cloud auf Viren und Malware.</p>
<div class="row" data-c="folderrow" hidden><input readonly data-c="folder" placeholder="Ordner auswählen"><button data-c="browse">Durchsuchen</button></div>
<button data-c="scan" style="min-width:66px">Prüfen</button> <button data-c="cancel" hidden>Abbrechen</button> <button data-c="report" hidden>Bericht</button>
<span data-c="status" hidden></span><pre data-c="output" hidden></pre></section>
<section class="schedule"><h3>Geplante Prüfung</h3><button data-c="schedule" style="width:77px">Erstellen</button><div class="details" data-c="schedulebox" hidden><p>Geplante Prüfungen sind in dieser Testversion noch nicht verfügbar.</p><button data-c="closeschedule">Schließen</button></div></section>
<section class="quarantine"><h3>Quarantäne</h3><div class="row"><span class="label">Dateien unter<br>Quarantäne</span><button data-c="quarantine" style="width:81px" disabled>Anzeigen</button></div><div class="row"><span class="label">Ordner unter<br>Quarantäne</span><input readonly value="Nicht eingerichtet" aria-label="Quarantäneordner"><button disabled style="width:100px" title="Quarantäne noch nicht freigegeben">Durchsuchen</button></div></section>
<section class="database"><h3>Virendefinitionsdatenbank</h3><div class="row"><span class="label">Letzte Aktualisierung</span><span data-c="date">–</span></div><div class="row"><span class="label">Datenbank<br>aktualisieren</span><button data-c="update" style="width:173px">Nach Aktualisierung suchen</button><span data-c="database"></span></div><div class="row"><span class="label">Virendatenbank vor der<br>Prüfung aktualisieren</span><button data-c="before" class="toggle" aria-pressed="false" aria-label="Virendatenbank vor der Prüfung aktualisieren"><span class="on" data-c="toggletext">AUS</span><span class="grip" aria-hidden="true">|||</span></button></div></section>
<section class="settings"><h3>Einstellungen</h3><div class="row"><span class="label">Dateien/Ordner<br>ausschließen</span><button data-c="exclude" style="width:100px">Durchsuchen</button><span data-c="excludevalue"></span></div><div class="row"><span class="label">Nur bestimmte<br>Dateitypen</span><button data-c="types" style="width:58px">Liste</button><span data-c="typevalue"></span></div>
<div class="details" data-c="picker" hidden><p data-c="pickertitle"></p><p data-c="pickerpath"></p><select size="7" data-c="choices" aria-label="Ordner"></select><button data-c="up">Übergeordnet</button> <button data-c="open">Öffnen</button> <button data-c="choose">Auswählen</button> <button data-c="clearfolder">Entfernen</button> <button data-c="closepicker">Abbrechen</button></div>
<div class="details" data-c="typebox" hidden><p>Nur Dateien mit diesen Endungen prüfen (durch Komma getrennt). Leer = alle Dateitypen.</p><input data-c="extensions" placeholder="pdf,txt,docx" style="width:250px"> <button data-c="savetypes">Speichern</button> <button data-c="closetypes">Abbrechen</button></div>
<div class="feedback" data-c="message" aria-live="polite"></div><details><summary>Testversion / technische Informationen</summary><p>ClamAV 1.5.5. Funde werden nur gemeldet. Quarantäne und geplante Prüfungen sind noch nicht aktiv. Prüfungen sind auf konfigurierte Pfade und Dateigrößen begrenzt.</p><p data-c="versions"></p></details></section>
<script>(function(){
<?php manage_core_script('clamav-ex4100','c'); ?>
let mode='full', before=false, busy=false, exclude='', types='', current='', pickerMode='folder', history=[];
function toggle(){part('before').setAttribute('aria-pressed',before?'true':'false');part('toggletext').textContent=before?'EIN':'AUS';}
function values(){part('excludevalue').textContent=exclude;part('typevalue').textContent=types;toggle();}
function refresh(){return call('status').then(d=>{if(!d.ok){say(d.error,false);return;} busy=d.busy;part('status').textContent=d.status;part('status').hidden=!busy&&d.status==='Bereit';part('date').textContent=d.date;part('database').textContent=busy?'Auftrag läuft':d.database?'Virendatenbank vorhanden.':'Keine Virendatenbank vorhanden.';part('versions').textContent=d.database;part('scan').disabled=busy;part('update').disabled=busy;part('cancel').hidden=!busy;part('report').hidden=!d.has_report;});}
function act(a,d){return call(a,d).then(r=>{say(r.ok?'Auftrag angenommen.':r.error,!!r.ok);return refresh();}).catch(e=>say(String(e),false));}
function save(next){return call('settings',{exclude:next.exclude,types:next.types,before:next.before?'1':'0'}).then(d=>{if(!d.ok){say(d.error,false);return false;}exclude=next.exclude;types=next.types;before=next.before;values();say('Einstellungen gespeichert.',true);return true;}).catch(e=>{say(String(e),false);return false;});}
root.querySelectorAll('[data-mode]').forEach(b=>b.onclick=()=>{mode=b.dataset.mode;root.querySelectorAll('[data-mode]').forEach(x=>x.classList.toggle('active',x===b));part('folderrow').hidden=mode!=='folder';part('description').textContent=mode==='system'?'Überprüfen Sie die Systemverzeichnisse Ihres My Cloud.':mode==='folder'?'Wählen Sie einen Ordner zur Prüfung.':'Überprüfen Sie Ihr My Cloud auf Viren und Malware.';});
function loadFolders(path){return call('folders',null,'&path='+encodeURIComponent(path)).then(d=>{if(!d.ok){say(d.error,false);return false;}current=path;part('pickerpath').textContent=path||'Freigaben';let s=part('choices');s.textContent='';d.folders.filter(p=>p!==path).forEach(p=>{let o=document.createElement('option');o.value=p;o.textContent=p.split('/').pop();s.appendChild(o);});part('up').disabled=!history.length;return true;});}
function picker(kind){pickerMode=kind;current='';history=[];part('pickertitle').textContent=kind==='exclude'?'Ordner ausschließen':'Ordner überprüfen';part('clearfolder').hidden=kind!=='exclude';part('picker').hidden=false;part('typebox').hidden=true;loadFolders('');}
function descend(){let p=part('choices').value;if(!p)return;history.push(current);loadFolders(p);}
part('browse').onclick=()=>picker('folder');
part('exclude').onclick=()=>picker('exclude');
part('open').onclick=descend;part('choices').ondblclick=descend;
part('up').onclick=()=>{if(history.length)loadFolders(history.pop());};
part('choose').onclick=()=>{let p=part('choices').value||current;if(!p){say('Bitte einen Ordner auswählen.',false);return;}if(pickerMode==='folder'){part('folder').value=p;part('picker').hidden=true;}else save({exclude:p,types:types,before:before}).then(ok=>{if(ok)part('picker').hidden=true;});};
part('clearfolder').onclick=()=>save({exclude:'',types:types,before:before}).then(ok=>{if(ok)part('picker').hidden=true;});
part('closepicker').onclick=()=>part('picker').hidden=true;
part('scan').onclick=()=>{if(mode==='folder'&&!part('folder').value){picker('folder');return;}act('scan',{mode:mode,path:part('folder').value,before:before?'1':'0'});};
part('cancel').onclick=()=>act('cancel',{});
part('update').onclick=()=>act('update',{});
part('report').onclick=()=>call('report').then(d=>{part('output').hidden=false;part('output').textContent=d.ok?d.report:d.error;});
part('schedule').onclick=()=>part('schedulebox').hidden=false;
part('closeschedule').onclick=()=>part('schedulebox').hidden=true;
part('before').onclick=()=>save({exclude:exclude,types:types,before:!before});
part('types').onclick=()=>{part('extensions').value=types;part('typebox').hidden=false;part('picker').hidden=true;};
part('savetypes').onclick=()=>save({exclude:exclude,types:part('extensions').value,before:before}).then(ok=>{if(ok)part('typebox').hidden=true;});
part('closetypes').onclick=()=>part('typebox').hidden=true;
call('settings').then(d=>{if(d.ok){before=d.before;exclude=d.exclude;types=d.types;values();}else say(d.error,false);});
refresh();
<?php manage_timer_script(3000); ?>
})();</script></div>
