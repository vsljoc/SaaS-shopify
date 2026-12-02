"use strict";
function planPrice(plan,currency,cycle) {
  const amount = plan==="Studio" ? (currency==="INR"?900:12) : 0;
  return new Intl.NumberFormat("en",{style:"currency",currency,maximumFractionDigits:0}).format(amount*(cycle==="Annual"?10:1));
}
function planComparison(category,currency,cycle) {
  const rows=[["Price / "+(cycle==="Annual"?"year":"month"),planPrice("Free",currency,cycle),planPrice("Studio",currency,cycle)],
    [category===commerce?"Products":"Pages","10","250"],["Storage","100 MB","5 GB"],["Team members","1","5"],["AI credits / month","0","100"],["Analytics","Basic","Detailed"],["Starter templates","Both","Both"],["Platform ads","Shown","Hidden"],["Custom domain","Unavailable","Included"]];
  return `<div class="scroll"><table><caption>${category} · illustrative plans · ${currency}</caption><thead><tr><th>Feature</th><th>Free</th><th>Studio</th></tr></thead><tbody>${rows.map(r=>"<tr>"+r.map((c,i)=>i?"<td>"+c+"</td>":"<th>"+c+"</th>").join("")+"</tr>").join("")}</tbody></table></div><p>Demo prices include illustrative taxes. Annual Studio is billed once for 12 months.</p>`;
}
