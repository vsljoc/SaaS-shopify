"use strict";
const ops=page==="07";
let theme=templates.find(t=>t.key===new URLSearchParams(location.search).get("template"))||templates[0];
let view="Overview",support="",sectionState="Ready";
const siteName=()=>{const w=readDemo("wizard",{});return w.step===6&&w.template===theme.key?w.name:theme.brand;};
const shop=()=>theme.category===commerce;
const records=()=>shop()?"Products":"Pages";
const queue=()=>shop()?"Orders":"Enquiries";
const publicUrl=()=>files[shop()?4:5]+"?template="+theme.key;
const groups=()=>ops?["Overview","Sites","Billing","Security centre","Audit log","Support session"]:["Overview",records(),queue(),"Site builder","Analytics","Team","Billing","Settings"];
function data(key,fallback){return readDemo((ops?"ops":theme.key)+"-"+key,fallback);}
function put(key,v){saveDemo((ops?"ops":theme.key)+"-"+key,v);}
function table(head,rows){return `<div class="scroll"><table><thead><tr>${head.map(h=>"<th>"+h+"</th>").join("")}</tr></thead><tbody>${rows.map(r=>"<tr>"+r.map(c=>"<td>"+c+"</td>").join("")+"</tr>").join("")}</tbody></table></div>`;}
function navigate(v){view=v;sectionState="Ready";draw();main.focus();}
function chart(values,label,unit){
 return `<figure><figcaption><strong>${label}</strong><small>Nov 23–29 · Demo daily totals · ${unit}</small></figcaption><div class="bars">${values.map((n,i)=>`<div><strong>${n}</strong><i style="height:${100*n/Math.max(...values)}px"></i><small>${23+i} Nov</small></div>`).join("")}</div></figure>`;
}
function overview(){
 const stats=ops?[["Active sites","18"],["Paid plans","12"],["MRR · INR","₹8,100"],["MRR · USD","$36"],["Overdue payments","2"],["Provisioning failures","1"]]:shop()?[["Sales · USD","$320"],["Orders","8"],["Awaiting fulfilment","2"],["Low stock","1"]]:[["Published pages","6"],["Blog posts","3"],["Enquiries","8"],["Visits","246"]];
 return `<div class="stats">${stats.map(([s,v])=>`<div><small>${s}</small><strong>${v}</strong></div>`).join("")}</div>${chart(ops?[2,3,1,4,2,5,1]:shop()?[32,48,40,80,32,48,40]:[12,32,25,54,41,33,49],ops?"New site activations":shop()?"Store sales":"Website traffic",ops?"sites":shop()?"USD":"visits")}<div class="grid"><article class="panel"><h2>${ops?"Needs attention":"Launch checklist"}</h2>${ops?'<p>One site is waiting for a provisioning retry.</p><button data-view="Sites">Review sites</button>':`<p>Review your first ${shop()?"product":"page"}, then preview the site before publishing.</p><button data-view="${records()}">Review ${records().toLowerCase()}</button>`}</article><article class="panel"><h2>${ops?"Security activity":shop()?"Recent orders":"Recent enquiries"}</h2><p>${ops?"Repeated login attempts · 09:42 UTC":shop()?"Order FS-108 · Awaiting fulfilment":"Site appraisal · New enquiry"}</p><button data-view="${ops?"Security centre":queue()}">Open details</button></article></div>`;
}
function getRows(){
 if(view==="Sites")return data(view,[["Form Supply","E-commerce","Ready"],["Northline Advisory","Dynamic Website","Failed"],["Maison Papier","E-commerce","Ready"]]);
 if(view==="Security centre")return data(view,[["Repeated login attempts","SEC-104 · High","Open"],["Role change","SEC-105 · Info","Resolved"]]);
 if(view==="Audit log")return data(view,[["Site created","Form Supply","Recorded"]]);
 if(view==="Team")return [["Mira Sen","Owner","Active"],["Alex Chen","Editor","Active"]];
 if(view===records())return data(view,shop()?theme.items.map((s,i)=>[s,"FS-10"+i+" · $"+[32,48,40][i],i===2?"Draft":"Published"]):[["Home","/","Published"],["Our work","/work","Published"],["Contact","/contact","Draft"]]);
 return shop()?[["FS-108","2 items · $80","Awaiting fulfilment"],["FS-107","1 item · $32","Fulfilled"]]:[["Site appraisal","29 Nov","New"],["Planning workshop","26 Nov","Reviewed"]];
}
function list(){
 const rows=getRows(), editable=!ops&&view===records();
 return `<div class="controls"><label>Search<input id="find" type="search"></label><label>Status<select id="filter"><option>All</option>${[...new Set(rows.map(r=>r[2]))].map(s=>"<option>"+esc(s)+"</option>").join("")}</select></label>${editable?`<button class="primary" id="add">Create ${shop()?"product":"page"}</button>`:""}</div><div id="rows"></div>`;
}
function fillRows(){
 const q=document.querySelector("#find").value.toLowerCase(),status=document.querySelector("#filter").value;
 const rows=getRows().map((r,i)=>({r,i})).filter(({r})=>r.join(" ").toLowerCase().includes(q)&&(status==="All"||r[2]===status));
 document.querySelector("#rows").innerHTML=rows.length?table([view==="Sites"?"Site":"Name / reference","Details","Status","Action"],rows.map(({r,i})=>[esc(r[0]),esc(r[1]),esc(r[2]),`<button data-record="${i}" aria-label="Open ${esc(r[0])}">Open</button>`])):notice("No matches. Clear the search or choose All statuses.");
}
function audit(action,subject){saveDemo("ops-Audit log",[[action,subject,"Recorded"],...readDemo("ops-Audit log",[])]);}
function record(i){
 const rows=getRows(),r=rows[i];
 if(!ops&&view===records()){edit(i);return;}
 modal(r[0],`<dl><dt>Context</dt><dd>${esc(r[1])}</dd><dt>Status</dt><dd>${esc(r[2])}</dd></dl>`+(view==="Sites"?`<details open><summary>Domain and provisioning</summary><p>${esc(r[0].toLowerCase().replaceAll(" ","-"))}.folio.example · ${r[2]==="Failed"?"Template step interrupted · PR-104":"Final check complete"}</p></details><p>Subscription · Studio | Usage · 2.1 GB of 5 GB</p><button id="siteAction">${r[2]==="Failed"?"Retry provisioning":r[2]==="Suspended"?"Resume site":"Suspend site"}</button>`:view==="Security centre"&&r[2]==="Open"?'<p>09:42 UTC · Form Supply · Request DEMO-104</p><button id="resolve">Mark resolved</button>':""));
 const action=dialog.querySelector("#siteAction");if(action)action.onclick=()=>{const next=r[2]==="Ready"?"Suspended":"Ready";modal(action.textContent,`<p>${next==="Suspended"?"Visitors will lose access to this demo site.":"This demo site will return to Ready."}</p><form class="form">${field("Reason (required)","reason","text",'required maxlength="160"')}<button>Confirm change</button></form>`);dialog.querySelector("form").onsubmit=e=>{e.preventDefault();r[2]=next;put(view,rows);audit(next+" · "+e.target.reason.value,r[0]);dialog.close();draw();};};
 const resolve=dialog.querySelector("#resolve");if(resolve)resolve.onclick=()=>{r[2]="Resolved";put(view,rows);audit("Security event resolved",r[0]);dialog.close();draw();};
}
function edit(i){
 const rows=getRows(),r=rows[i]||["","","Draft"];
 modal(i===undefined?"Create "+(shop()?"product":"page"):"Edit "+r[0],`<form class="form">${field("Title","title","text",'required maxlength="80" value="'+esc(r[0])+'"')}${field(shop()?"SKU and display price":"URL path","detail","text",'required maxlength="80" value="'+esc(r[1])+'"')}<label>Status<select name="status"><option>Draft</option><option ${r[2]==="Published"?"selected":""}>Published</option></select></label><button class="primary">Save demo record</button></form>`);
 dialog.querySelector("form").onsubmit=e=>{e.preventDefault();const f=e.target.elements;rows[i??rows.length]=[f.title.value,f.detail.value,f.status.value];put(view,rows);dialog.close();draw();};
}
function content(){
 if(sectionState!=="Ready")return notice({Loading:"Loading demo records…",Empty:"No records yet. Return to the populated demo to explore the workflow.",Error:"The demo request failed. Retry to reload this view.",Denied:"Permission denied. This role cannot access the requested view."}[sectionState])+'<button data-view="'+view+'">'+(sectionState==="Error"?"Retry":"Return to populated demo")+'</button>';
 if(view==="Overview")return overview();
 if(view==="Billing")return ops?table(["Currency","Monthly recurring revenue","Paid plans"],[["INR","₹8,100","9"],["USD","$36","3"]]):'<article class="panel"><h2>Free plan</h2><p>Storage this month · 64 MB of 100 MB</p><progress value="64" max="100">64%</progress><p>Platform ads enabled · One owner · Basic analytics</p>'+navLink(files[0]+"#pricing","Compare plans")+'</article>';
 if(view==="Analytics")return notice("Detailed analytics requires Studio. Your basic dashboard is available on the Free plan.")+'<button data-view="Billing">Review plan</button>';
 if(view==="Settings")return `<article class="panel"><h2>Site profile</h2><p>${esc(siteName())} · ${theme.category}</p><p>Theme · ${theme.name}</p>${navLink(previewUrl(theme),"Preview template")}</article>`;
 if(view==="Site builder")return `<div class="builder"><aside><h3>Sections</h3><ol>${theme.blocks.map(b=>"<li>"+b+"</li>").join("")}</ol></aside><article class="canvas">${art(theme.design)}<h2 id="liveTitle">${esc(data("headline",theme.headline))}</h2></article><form class="form" id="builder"><h3>Hero settings</h3>${field("Heading","heading","text",'required maxlength="80" value="'+esc(data("headline",theme.headline))+'"')}<button>Save demo draft</button><output></output></form></div>`;
 if(view==="Support session")return `<form class="form panel" id="session"><h2>Start a support session</h2><p>Read-only access expires after 15 minutes. The session is recorded in the demo audit log.</p><label>Site<select name="tenant">${["Form Supply","Northline Advisory"].map(s=>"<option>"+s+"</option>").join("")}</select></label>${field("Reason","reason")}${field("Ticket reference","ticket")}<button>Enter read-only session</button></form>`;
 return list();
}
function draw(){
 main.className=ops?"ops":"customer";
 main.innerHTML=`<div class="shell"><aside class="rail"><b class="brand">Folio</b><small>${ops?"Platform operations":"Site workspace"}</small><nav>${groups().map(v=>`<button data-view="${v}" ${v===view?'aria-current="page"':''}>${v}</button>`).join("")}</nav></aside><div class="desk"><header class="top">${ops?"<b>Central platform</b>":`<label>Site <select id="switch">${templates.map(t=>`<option value="${t.key}" ${theme.key===t.key?"selected":""}>${esc(t===theme?siteName():t.brand)}</option>`).join("")}</select></label><a href="${publicUrl()}">View website</a>`}<small>${ops?"Super admin":"Workspace owner"} · Demo</small></header><div class="work"><small>${ops?"Operations":esc(siteName())} / ${view}</small><header class="row"><h1>${view}</h1><label>Review state<select id="state">${["Ready","Loading","Empty","Error","Denied"].map(s=>`<option ${s===sectionState?"selected":""}>${s}</option>`).join("")}</select></label></header>${content()}</div></div></div>`;
 document.querySelector("#state").onchange=e=>{sectionState=e.target.value;draw();};
 const sw=document.querySelector("#switch");if(sw)sw.onchange=e=>{theme=templates.find(t=>t.key===e.target.value);navigate("Overview");};
 const find=document.querySelector("#find");if(find){fillRows();find.oninput=fillRows;document.querySelector("#filter").onchange=fillRows;}
 const add=document.querySelector("#add");if(add)add.onclick=()=>edit();
 const builder=document.querySelector("#builder");if(builder){builder.heading.oninput=()=>{document.querySelector("#liveTitle").textContent=builder.heading.value;builder.querySelector("output").textContent="Unsaved changes";};builder.onsubmit=e=>{e.preventDefault();put("headline",builder.heading.value);builder.querySelector("output").textContent="Demo draft saved";};}
 const session=document.querySelector("#session");if(session)session.onsubmit=e=>{e.preventDefault();support=session.tenant.value;audit("Support session started · "+session.ticket.value,support);main.innerHTML=`<header class="support">Support session — acting as ${esc(support)} · Read only <button id="end">End session</button></header><section class="wrap"><h1>${esc(support)}</h1><p>Site overview · Read-only support access</p><p>Studio plan · 2.1 GB of 5 GB used</p></section>`;const timeout=setTimeout(end,900000);function end(){clearTimeout(timeout);audit("Support session ended",support);support="";navigate("Audit log");}document.querySelector("#end").onclick=end;};
}
main.onclick=e=>{const b=e.target.closest("button");if(!b)return;if(b.dataset.view)navigate(b.dataset.view);if(b.hasAttribute("data-record"))record(Number(b.dataset.record));};
draw();
