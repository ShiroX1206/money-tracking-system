async function postForm(form, endpoint, output, key) {
  const box=document.querySelector(output); box.textContent='Generating…';
  try {
    const data=new FormData(form);
    const res=await fetch(endpoint,{method:'POST',body:data});
    const json=await res.json();
    if(!res.ok || !json.ok) throw new Error(json.error||'Request failed');
    box.textContent=json[key];
  } catch(err) { box.textContent='Error: '+err.message; }
}
document.addEventListener('DOMContentLoaded',()=>{
 const ask=document.getElementById('ask');
 if(ask) ask.addEventListener('submit',async e=>{
   e.preventDefault(); const chat=document.getElementById('chat');
   const q=ask.question.value.trim(); if(!q)return;
   const user=document.createElement('p'); user.className='bubble user';user.textContent='You: '+q;chat.append(user);
   const answer=document.createElement('p');answer.className='bubble assistant';answer.textContent='Assistant: thinking…';chat.append(answer);
   try{const r=await fetch('index.php?page=ai',{method:'POST',body:new FormData(ask)});const j=await r.json();if(!r.ok||!j.ok)throw new Error(j.error||'Request failed');answer.textContent='Assistant: '+j.answer;}
   catch(err){answer.textContent='Assistant error: '+err.message;}
   ask.question.value='';
 });
 const report=document.getElementById('reportForm');
 if(report) report.addEventListener('submit',e=>{e.preventDefault();postForm(report,'index.php?page=report','#report','report');});
});
