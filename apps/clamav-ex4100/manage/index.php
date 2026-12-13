<?php
// WD-inspired administrative layout for independent ClamAV app.
// Uses Paul's security helpers, NOT the vendor's privileged PHP scripts.
require __DIR__.'/manage_helpers.php';
manage_require_admin('clamav-ex4100');
header('Content-Type: text/html; charset=utf-8');
header('Cache-Control: no-store');
?>
<div id="wdclam-ui" class="wdclam-ui">
<style>
#wdclam-ui{font:13px Arial,sans-serif;color:#343a40;background:#f8fafc;padding:16px;box-sizing:border-box}
#wdclam-ui *{box-sizing:border-box}
#wdclam-ui .wd-top{background:#164f79;color:#fff;padding:18px 22px;display:flex;align-items:center;justify-content:space-between}
#wdclam-ui .wd-title{font-size:21px;font-weight:600;letter-spacing:.1px}
#wdclam-ui .wd-subtitle{opacity:.9;font-size:12px}
#wdclam-ui .wd-tabs{background:#e8edf2;border-bottom:1px solid #c8d1d9;display:flex;flex-wrap:wrap}
#wdclam-ui .wd-tabs button{border:0;border-bottom:3px solid transparent;background:transparent;padding:12px 18px;font:inherit;color:#344b5c;cursor:pointer}
#wdclam-ui .wd-tabs button[aria-selected="true"]{color:#14517b;background:white;border-color:#00a0df;font-weight:bold}
#wdclam-ui .wd-panel{background:white;border:1px solid #d6dfe7;border-top:0;padding:24px;min-height:240px}
#wdclam-ui .wd-card{padding:18px;border:1px solid #dce5ec;background:#fcfdff;margin-bottom:16px}
#wdclam-ui .wd-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(210px,1fr));gap:16px}
#wdclam-ui .wd-label{font-size:12px;color:#667789;margin-bottom:7px}
#wdclam-ui .wd-value{font-size:18px;color:#203a4c}
#wdclam-ui .wd-warning{background:#fff7e7;border-left:4px solid #d99a29;padding:12px;margin:15px 0}
#wdclam-ui .wd-note{font-size:12px;color:#5a6873;line-height:1.55}
#wdclam-ui button[disabled]{opacity:.5;cursor:not-allowed}
#wdclam-ui .wd-refresh{background:#2178a5;border:0;color:white;padding:8px 14px;cursor:pointer}
#wdclam-ui .wd-status{font-weight:bold;color:#a23a2b}
#wdclam-ui [hidden]{display:none!important}
</style>
<div class="wd-top">
  <div><div class="wd-title">Anti-Virus Essentials</div><div class="wd-subtitle">EX4100 / ClamAV 1.5.5 – independent edition</div></div>
  <div><span class="wd-status" data-status>Not validated</span> &nbsp; <button type="button" class="wd-refresh" data-refresh>Refresh</button></div>
</div>
<div class="wd-tabs" role="tablist" aria-label="Anti-Virus Essentials">
 <button type="button" role="tab" data-tab="overview" aria-selected="true">Overview</button>
 <button type="button" role="tab" data-tab="scan" aria-selected="false">Scan</button>
 <button type="button" role="tab" data-tab="reports" aria-selected="false">Reports</button>
 <button type="button" role="tab" data-tab="quarantine" aria-selected="false">Quarantine</button>
 <button type="button" role="tab" data-tab="settings" aria-selected="false">Settings</button>
</div>
<section class="wd-panel" data-panel="overview">
 <div class="wd-grid">
  <div class="wd-card"><div class="wd-label">ClamAV engine</div><div class="wd-value" data-engine>Not verified</div></div>
  <div class="wd-card"><div class="wd-label">Signature database</div><div class="wd-value" data-signatures>No independent database yet</div></div>
  <div class="wd-card"><div class="wd-label">Protection state</div><div class="wd-value" data-protection>Disabled</div></div>
 </div>
 <div class="wd-warning">Development preview: no scans, quarantine, deletion or automatic updates are enabled. The installed WD Anti-Virus Essentials app remains untouched.</div>
</section>
<section class="wd-panel" data-panel="scan" hidden><h3>Scan</h3><p class="wd-note">On-demand and scheduled scanning will become available only after ARMv7 32-KiB binary and NAS RAM tests.</p><button disabled>Scan now</button></section>
<section class="wd-panel" data-panel="reports" hidden><h3>Reports</h3><p class="wd-note">No scan reports from this new app exist yet.</p></section>
<section class="wd-panel" data-panel="quarantine" hidden><h3>Quarantine</h3><p class="wd-note">Quarantine operations are intentionally disabled; the WD original's quarantine share is not accessed.</p></section>
<section class="wd-panel" data-panel="settings" hidden><h3>Settings</h3><p class="wd-note">Signatures will be maintained by a dedicated FreshClam instance in a separate data directory. No original WD settings will be overwritten.</p></section>
<p class="wd-note" data-message></p>
<script>
(function(){
const root=document.getElementById('wdclam-ui');
if(!root)return;
const q=s=>root.querySelector(s);
const buttons=Array.from(root.querySelectorAll('[data-tab]'));
buttons.forEach(b=>b.addEventListener('click',()=>{
  buttons.forEach(x=>x.setAttribute('aria-selected', x===b?'true':'false'));
  root.querySelectorAll('[data-panel]').forEach(p=>{p.hidden=p.dataset.panel!==b.dataset.tab;});
}));
const api='/apps/clamav-ex4100/api.php?action=status';
function refresh(){
  fetch(api,{credentials:'same-origin',headers:{'X-Requested-With':'XMLHttpRequest'},cache:'no-store'})
  .then(r=>{if(!r.ok)throw Error('HTTP '+r.status);return r.json();})
  .then(data=>{
    q('[data-engine]').textContent=data.engine||'Not verified';
    q('[data-signatures]').textContent=data.database||'No independent database yet';
    q('[data-protection]').textContent='Disabled';
    q('[data-status]').textContent=data.validated?'Ready for test':'Not validated';
    q('[data-status]').style.color=data.validated?'#d7f0dc':'#ffe6c6';
    q('[data-message]').textContent=data.message||'';
  }).catch(e=>{q('[data-message]').textContent='Cannot read dashboard status: '+e.message;});
}
q('[data-refresh]').addEventListener('click',refresh);
refresh();
})();
</script>
</div>
