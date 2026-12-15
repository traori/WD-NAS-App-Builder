<?php
require __DIR__.'/manage_helpers.php';
manage_require_admin('clamav-ex4100');
header('Content-Type: text/html; charset=utf-8');
?>
<div id="clamav-ex4100-manage">
<style>
#clamav-ex4100-manage{font:12px Arial,sans-serif;color:#40535d;background:#f7f7f7;padding:12px 20px;max-width:808px;box-sizing:border-box}
#clamav-ex4100-manage *{box-sizing:border-box}
#clamav-ex4100-manage h2,#clamav-ex4100-manage h3{font-size:18px;font-weight:400;margin:0 0 14px;color:#405762}
#clamav-ex4100-manage h2{display:flex;align-items:center;gap:14px;margin-bottom:32px}
#clamav-ex4100-manage section{padding:24px 0;border-top:1px solid #c5c5c5}
#clamav-ex4100-manage section:first-of-type{border:0;padding-top:0}
#clamav-ex4100-manage button{font:11px Arial,sans-serif;color:#40535d;background:linear-gradient(#fff,#ddd);border:1px solid #c6c6c6;border-radius:0;min-height:27px;padding:5px 16px;cursor:pointer;margin:0 2px 0 0}
#clamav-ex4100-manage button.active{background:linear-gradient(#00a5ee,#007bb8);color:white;border-color:#007eb9}
#clamav-ex4100-manage button:disabled{opacity:.45;cursor:default}
#clamav-ex4100-manage p{margin:28px 0 14px}
#clamav-ex4100-manage .row{display:flex;align-items:center;gap:8px;min-height:40px;flex-wrap:wrap}
#clamav-ex4100-manage .label{width:127px;color:#7a8a91}
#clamav-ex4100-manage input,#clamav-ex4100-manage select{font:12px Arial,sans-serif;border:1px solid #ccc;padding:5px;max-width:100%;background:#eee;color:#40535d}
#clamav-ex4100-manage pre{white-space:pre-wrap;overflow-wrap:anywhere;max-height:250px;overflow:auto;background:white;padding:8px}
#clamav-ex4100-manage [hidden]{display:none!important}
</style>
<h2><img src="/apps/clamav-ex4100/logo.svg" width="32" height="32" alt="">Anti-Virus Essentials</h2>
<section><h3>Jetzt prüfen</h3>
<div><button data-mode="full" class="active">Vollständige Prüfung</button><button data-mode="folder">Ordnerüberprüfung</button><button data-mode="system">Systemprüfung</button></div>
<p data-c="description">Überprüfen Sie Ihr My Cloud auf Viren und Malware.</p>
<div data-c="folderrow" hidden><select data-c="folder"></select><button data-c="browse">Durchsuchen</button></div>
<button data-c="scan">Prüfen</button><button data-c="cancel" disabled>Abbrechen</button><button data-c="report">Bericht</button>
<span data-c="status"></span><pre data-c="output" hidden></pre></section>
<section><h3>Geplante Prüfung</h3><button data-c="schedule">Erstellen</button><span data-c="scheduletext">Noch nicht eingerichtet</span><div data-c="schedulebox" hidden><p>Die automatische Ausführung wird erst nach dem Lifecycle-Test aktiviert.</p></div></section>
<section><h3>Quarantäne</h3><div class="row"><span class="label">Dateien unter<br>Quarantäne</span><button data-c="quarantine">Anzeigen</button></div><div class="row"><span class="label">Ordner unter<br>Quarantäne</span><input readonly value="App-interne Quarantäne"><button disabled>Durchsuchen</button></div><div data-c="qinfo" hidden>In dieser Testversion werden Funde nur gemeldet. Keine Dateien werden automatisch verschoben oder gelöscht.</div></section>
<section><h3>Virendefinitionsdatenbank</h3><div class="row"><span class="label">Letzte Aktualisierung</span><span data-c="date">–</span></div><div class="row"><span class="label">Datenbank<br>aktualisieren</span><button data-c="update">Nach Aktualisierung suchen</button><span data-c="database"></span></div><div class="row"><span class="label">Virendatenbank vor der<br>Prüfung aktualisieren</span><button data-c="before">AUS</button></div></section>
<section><h3>Einstellungen</h3><div class="row"><span class="label">Dateien/Ordner<br>ausschließen</span><button data-c="exclude">Durchsuchen</button><input data-c="exclusions" hidden placeholder="Ein Pfad pro Zeile"></div><div class="row"><span class="label">Nur bestimmte<br>Dateitypen</span><button data-c="types">Liste</button><input data-c="extensions" hidden placeholder="pdf,txt,docx"></div><button data-c="save" hidden>Speichern</button><span data-c="message"></span></section>
<small>ClamAV 1.5.5 – EX4100 Testversion, Funde werden nur gemeldet.</small>
<script>(function(){
<?php manage_core_script('clamav-ex4100','c'); ?>
let mode='full', before=false, busy=false;
function refresh(){return call('status').then(d=>{if(!d.ok){say(d.error,false);return;} busy=d.busy;part('status').textContent=d.status;part('date').textContent=d.date;part('database').textContent=d.database;part('scan').disabled=busy;part('update').disabled=busy;part('cancel').disabled=!busy;});}
function act(a,d){return call(a,d).then(r=>{say(r.ok?'Auftrag angenommen.':r.error,!!r.ok);return refresh();}).catch(e=>say(String(e),false));}
root.querySelectorAll('[data-mode]').forEach(b=>b.onclick=()=>{mode=b.dataset.mode;root.querySelectorAll('[data-mode]').forEach(x=>x.classList.toggle('active',x===b));part('folderrow').hidden=mode!=='folder';part('description').textContent=mode==='system'?'Überprüfen Sie die Systemverzeichnisse Ihres My Cloud.':mode==='folder'?'Wählen Sie einen Ordner zur Prüfung.':'Überprüfen Sie Ihr My Cloud auf Viren und Malware.';});
function browse(path){call('folders',null,'&path='+encodeURIComponent(path||'')).then(d=>{if(!d.ok){say(d.error,false);return;}let s=part('folder');s.textContent='';d.folders.forEach(p=>{let o=document.createElement('option');o.value=p;o.textContent=p;s.appendChild(o);});});}
part('browse').onclick=()=>browse(part('folder').value);
part('scan').onclick=()=>act('scan',{mode:mode,path:part('folder').value,before:before?'1':'0'});
part('cancel').onclick=()=>act('cancel',{});
part('update').onclick=()=>act('update',{});
part('report').onclick=()=>call('report').then(d=>{part('output').hidden=false;part('output').textContent=d.ok?d.report:d.error;});
part('schedule').onclick=()=>{part('schedulebox').hidden=!part('schedulebox').hidden;};
part('quarantine').onclick=()=>{part('qinfo').hidden=!part('qinfo').hidden;};
part('before').onclick=()=>{before=!before;part('before').textContent=before?'EIN':'AUS';part('before').classList.toggle('active',before);};
part('exclude').onclick=()=>{part('exclusions').hidden=false;part('save').hidden=false;};
part('types').onclick=()=>{part('extensions').hidden=false;part('save').hidden=false;};
part('save').onclick=()=>act('settings',{exclude:part('exclusions').value,types:part('extensions').value,before:before?'1':'0'});
call('settings').then(d=>{if(d.ok){before=d.before;part('before').textContent=before?'EIN':'AUS';part('before').classList.toggle('active',before);part('exclusions').value=d.exclude;part('extensions').value=d.types;}});
browse('');refresh();
<?php manage_timer_script(3000); ?>
})();</script></div>
