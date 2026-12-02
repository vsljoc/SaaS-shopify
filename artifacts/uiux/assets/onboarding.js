"use strict";
const steps=["Category","Site address","Plan","Template","Brand","Review","Provisioning"];
const fresh={step:0,category:"",name:"",slug:"",plan:"Free",currency:"INR",cycle:"Monthly",template:"",color:"#205849"};
let draft={...fresh,...readDemo("wizard",{})};
let timer,progressTimer;
const save=()=>saveDemo("wizard",draft);
const select=(name,options)=>`<label>${name}<select name="${name}">${options.map(v=>`<option ${draft[name]===v?"selected":""}>${v}</option>`).join("")}</select></label>`;
function slugMessage(s){
 if(!/^[a-z0-9](?:[a-z0-9-]{1,28}[a-z0-9])$/.test(s))return "Use 3–30 lowercase letters, digits or interior hyphens.";
 if(["admin","www","support"].includes(s))return "Reserved address. Choose another.";
 if(["demo","northline"].includes(s))return "This demo address is taken.";
 return "";
}
function go(n){clearTimeout(timer);clearTimeout(progressTimer);draft.step=n;save();render();main.focus();}
function render(){
 const i=draft.step;
 const chosen=templates.find(t=>t.key===draft.template);
 const screens=[
 `<h1>What are you building?</h1><p>Choose a category to see its plans and templates.</p><div class="grid">${[commerce,dynamic].map((s,j)=>`<label class="option"><input type="radio" name="category" value="${s}" required ${draft.category===s?"checked":""}><strong>${s}</strong><span>${j?"Services, pages, portfolios and enquiries.":"Products, checkout, orders and customers."}</span></label>`).join("")}</div>`,
 `<h1>Name your site</h1>${field("Business or site name (required)","name","text",'required maxlength="80" value="'+esc(draft.name)+'"')}${field("Site address · .folio.example","slug","text",'required maxlength="30" value="'+esc(draft.slug)+'" aria-describedby="availability"')}<p>Try “demo” for a taken address or “admin” for a reserved address.</p><p role="status" id="availability"></p><button type="button" id="offline">Preview network error</button>`,
 `<h1>Choose your plan</h1><div class="controls">${select("currency",["INR","USD"])}${select("cycle",["Monthly","Annual"])}${select("plan",["Free","Studio"])}</div><div id="compare"></div>`,
 `<h1>Choose a starting point</h1><p>You can edit the text, colour and sections later.</p><div class="grid">${templates.filter(t=>t.category===draft.category).map(t=>card(t,true)).join("")}</div><p id="choice" role="status">Selected: ${chosen?.name||"Choose a template"}</p>`,
 `<h1>Set your brand</h1>${field("Display name","name","text",'required maxlength="80" value="'+esc(draft.name)+'"')}${field("Brand colour","color","color",'value="'+esc(draft.color)+'"')}<p>Your chosen colour applies to your site theme.</p>`,
 `<h1>Review your site</h1><dl>${Object.entries({"Site":draft.name,"Address":draft.slug+".folio.example","Category":draft.category,"Template":chosen?.name,"Plan":draft.plan,"Billing":draft.currency+" · "+draft.cycle,"Due today":planPrice(draft.plan,draft.currency,draft.cycle),"Tax / fees":"Included / none (demo)","Renewal":draft.plan==="Free"?"Free tier":draft.cycle+" at the displayed price","Platform ads":draft.plan==="Free"?"Shown":"Hidden"}).map(([k,v])=>`<dt>${k}</dt><dd>${esc(v)}</dd>`).join("")}</dl><p>This checkout simulation uses no payment details.</p>`,
 '<h1>Preparing your site</h1><div id="progress"></div>'
 ];
 main.innerHTML=`<div class="wrap"><header class="top"><a class="brand" href="${files[0]}">Folio</a><span>Site setup · Owner</span></header><div class="wizard"><aside><h2>Create a site</h2><ol>${steps.map((s,j)=>`<li ${i===j?'aria-current="step"':''}>${s}</li>`).join("")}</ol></aside><form class="form panel" id="wizard"><small>Step ${i+1} of ${steps.length}</small>${screens[i]}<div class="actions">${i>0&&i<6?'<button type="button" id="back">Back</button>':''}${i<6?`<button class="primary" id="next" ${i===3&&!chosen?"disabled":""}>${i===5?(draft.plan==="Free"?"Prepare demo site":"Preview payment"):"Continue"}</button>`:""}</div></form></div></div>`;
 const f=document.querySelector("#wizard");
 const back=document.querySelector("#back");if(back)back.onclick=()=>go(i-1);
 f.oninput=e=>{const el=e.target;if(!Object.hasOwn(fresh,el.name))return;if(el.name==="category"&&draft.category!==el.value)draft.template="";draft[el.name]=el.value;save();if(el.name==="slug")checkSlug();if(i===2)compare();};
 function compare(){document.querySelector("#compare").innerHTML=planComparison(draft.category,draft.currency,draft.cycle);}
 function checkSlug(){const out=document.querySelector("#availability");clearTimeout(timer);f.slug.setCustomValidity("Checking address.");out.textContent="Checking demo availability…";timer=setTimeout(()=>{const error=slugMessage(f.slug.value);out.textContent=error||"Available in demo.";f.slug.setCustomValidity(error);},280);}
 if(i===1){if(draft.slug)checkSlug();document.querySelector("#offline").onclick=e=>{clearTimeout(timer);f.slug.setCustomValidity("Retry the availability check.");document.querySelector("#availability").textContent="Connection interrupted. Retry the availability check.";e.target.textContent="Retry check";e.target.onclick=checkSlug;};}
 if(i===2)compare();
 f.querySelectorAll("[data-choice]").forEach(b=>b.onclick=()=>{draft.template=b.dataset.choice;save();render();document.querySelector("#next").focus();});
 f.onsubmit=e=>{e.preventDefault();if(i>=6)return;if(i===5&&draft.plan==="Studio"){payment();return;}go(i+1);};
 if(i===6)provision();
}
function payment(){
 modal("Confirming demo payment",'<p>Waiting for simulated provider confirmation. Select a test outcome.</p><div class="controls"><button id="confirm">Confirm demo payment</button><button id="fail">Simulate failure</button><button id="cancel">Cancel payment</button></div>');
 dialog.querySelector("#confirm").onclick=()=>{dialog.close();go(6);};
 dialog.querySelector("#cancel").onclick=()=>dialog.close();
 dialog.querySelector("#fail").onclick=()=>{modal("Payment failed",notice("Demo reference PAY-104. Retry to continue.")+'<button id="retry">Retry payment</button>');dialog.querySelector("#retry").onclick=payment;};
}
function provision(){
 const stages=["Site record","Database","Migrations","Template","Domain","Final check"];let done=0;
 const target=document.querySelector("#progress");
 function tick(){target.innerHTML=`<ol>${stages.map((s,i)=>`<li>${s} · ${i<done?"Complete":i===done?"Preparing":"Queued"}</li>`).join("")}</ol>`+(done===6?`<h2>Demo site ready</h2><p>Review the site, edit your first page and check your domain before publishing.</p>${navLink(files[2]+"?template="+draft.template,"Open site workspace",true)} <button type="button" id="restart">Start again</button>`:'<button type="button" id="interrupt">Simulate interruption</button>');
 if(done===6){document.querySelector("#restart").onclick=()=>{draft={...fresh};go(0);};return;}
 document.querySelector("#interrupt").onclick=()=>{clearTimeout(progressTimer);target.innerHTML=notice("Provisioning paused · Demo incident PR-104.")+'<button type="button" id="retry">Retry this step</button>';document.querySelector("#retry").onclick=tick;};
 progressTimer=setTimeout(()=>{done++;tick();},600);}
 tick();
}
render();
