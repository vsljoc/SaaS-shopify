"use strict";
const main = document.querySelector("main");
const page = document.body.dataset.page;
const base = page === "preview" ? "../" : "";
const files = ["04-public-marketing-and-auth", "05-onboarding", "06-customer-admin", "07-super-admin", "08-ecommerce-storefront", "09-dynamic-website"].map(name => base + name + "-prototype.html");
const labels = ["Public site", "Onboarding", "Customer admin", "Super admin", "Storefront", "Dynamic site"];
const commerce = "E-commerce", dynamic = "Dynamic Website";
const templates = [
  {key:"ecommerce-modern-store", name:"Modern Store", brand:"Form Supply", category:commerce, desc:"A minimal print shop built around a searchable collection.", tone:"#134b38", paper:"#f7f7ed", design:"arch", headline:"Art for everyday rooms.", intro:"Graphic editions on textured paper, made for the places you spend time.", items:["Arc study","Folded field","Signal print"], blocks:["hero","catalogue","promotion","reviews","newsletter"]},
  {key:"ecommerce-editorial-boutique", name:"Editorial Boutique", brand:"Maison Papier", category:commerce, desc:"An editorial boutique for slow collections and brand stories.", tone:"#74352f", paper:"#fbf2e7", design:"fold", headline:"The shape of stillness", intro:"A collection of quiet compositions, drawn from the folds of paper and cloth.", items:["Ochre fold","Studio diptych","Soft interval"], blocks:["hero","story","catalogue","reviews","newsletter"]},
  {key:"dynamic-business-professional", name:"Business Professional", brand:"Northline Advisory", category:dynamic, desc:"A service-led practice with case studies and a clear enquiry path.", tone:"#23445c", paper:"#f3f7f6", design:"plan", headline:"A clearer plan for your next site.", intro:"Independent planning and feasibility advice for growing organisations.", items:["Site appraisal","Feasibility studies","Delivery planning"], blocks:["hero","proof","services","story","reviews","faq","contact"]},
  {key:"dynamic-creative-portfolio", name:"Creative Portfolio", brand:"Offset Office", category:dynamic, desc:"A graphic studio index for selected work and project enquiries.", tone:"#342453", paper:"#eee9fa", design:"signal", headline:"Identity in motion.", intro:"An independent design office working across identity, lettering and print.", items:["Signal Assembly","Common Ground","Interval Festival"], blocks:["hero","projects","story","services","reviews","contact"]}
].map(t => ({...t, version:"1.0", status:"Demo", supportedBlocks:t.blocks}));
function esc(value) {
  return String(value).replace(/[&<>"']/g, c => ({"&":"&amp;","<":"&lt;",">":"&gt;",'"':"&quot;","'":"&#39;"}[c]));
}
function previewUrl(t) { return base + "templates/" + t.key + ".html"; }
function art(kind, variant=0) {
  const palettes = [["#ded8b9","#205849","#ee875b"],["#ebc8a8","#843c36","#d18a43"],["#d4e5e4","#30506a","#7ca6a7"],["#d8c6ff","#36264e","#e9783a"]];
  const i = ["arch","fold","plan","signal"].indexOf(kind);
  const [bg,ink,accent] = palettes[(i+variant)%4];
  const shapes = [
    '<circle cx="235" cy="105" r="54" fill="'+accent+'"/>'+Array.from({length:7},(_,n)=>'<path d="M '+(48+n*14)+' 290 v-100 a '+(115-n*14)+' '+(115-n*14)+' 0 0 1 '+(230-n*28)+' 0 v100" fill="none" stroke="'+ink+'" stroke-width="8"/>').join(""),
    '<path fill="'+ink+'" d="M0 255 94 38 156 225 212 22 320 224V320H0Z"/><path fill="'+accent+'" d="m94 38 62 187-95 95zm118-16 108 202v96l-150-40z"/>',
    Array.from({length:6},(_,n)=>'<path d="m'+(24+n*16)+' '+(155+n*12)+' 125-75 85 48 -124 76z" fill="'+bg+'" stroke="'+ink+'" stroke-width="3"/>').join("")+'<path d="m118 224 125-75 35 20-125 75z" fill="'+accent+'"/>',
    Array.from({length:8},(_,n)=>'<ellipse cx="160" cy="160" rx="137" ry="45" transform="rotate('+n*22.5+' 160 160)" fill="none" stroke="'+(n%2?ink:accent)+'" stroke-width="7"/>').join("")
  ];
  return '<svg class="art" role="img" aria-label="'+kind+' geometric composition" viewBox="0 0 320 320" preserveAspectRatio="xMidYMid slice"><path fill="'+bg+'" d="M0 0h320v320H0z"/>'+shapes[i]+'</svg>';
}
function card(t, choose=false) {
  return `<article class="card"><a aria-label="Preview ${t.name}" href="${previewUrl(t)}">${art(t.design)}</a><div><small>${t.category}</small><h3>${t.name}</h3><p>${t.desc}</p><a href="${previewUrl(t)}" ${choose?'target="_blank" rel="noopener"':''}>Preview${choose?' (new tab)':''}</a> ${choose?`<button type="button" data-choice="${t.key}">Choose template</button>`:""}</div></article>`;
}
const review = document.querySelector("#review");
review.innerHTML = `<span>Folio / Design review</span><strong>Prototype · demo data</strong><label>Explore <select id="jump"><option value="">Choose a prototype</option>${labels.map((s,i)=>`<option value="${i}" ${Number(page)===i+4?"selected":""}>${s}</option>`).join("")}</select></label>`;
document.querySelector("#jump").onchange = e => { if(e.target.value !== "") location.href=files[Number(e.target.value)]; };
const dialog = document.querySelector("#dialog");
function modal(title, html) {
  if(dialog.open) dialog.close();
  dialog.innerHTML = `<header class="row"><h2 id="dialog-title">${esc(title)}</h2><button type="button" id="close">Close</button></header>${html}`;
  dialog.querySelector("#close").onclick=()=>dialog.close();
  dialog.showModal();
}
function field(label,name,type="text",attrs="required") {
  return `<label>${label}<input name="${name}" type="${type}" ${attrs}></label>`;
}
function notice(message){return `<p class="notice" role="status">${esc(message)}</p>`;}
function readDemo(key, fallback) {
  try {return JSON.parse(sessionStorage.getItem("folio-demo-"+key)) ?? fallback;} catch {return fallback;}
}
function saveDemo(key,value){try{sessionStorage.setItem("folio-demo-"+key,JSON.stringify(value));}catch{/* Browsers can disable session storage for local files. */}}
function navLink(url,text,primary=false){return `<a class="${primary?"button primary":"button"}" href="${url}">${text}</a>`;}
