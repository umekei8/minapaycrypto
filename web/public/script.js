const menu=document.querySelector('.menu');const nav=document.querySelector('.nav');
function closeMenu(){menu.setAttribute('aria-expanded','false');nav.classList.remove('is-open')}
menu.addEventListener('click',()=>{const open=menu.getAttribute('aria-expanded')!=='true';menu.setAttribute('aria-expanded',String(open));nav.classList.toggle('is-open',open)});
nav.querySelectorAll('a').forEach(a=>a.addEventListener('click',closeMenu));
window.addEventListener('resize',()=>{if(window.innerWidth>1200)closeMenu()});
document.addEventListener('keydown',e=>{if(e.key==='Escape')closeMenu()});

// Contact forms (merchant / agent pages): sent to the platform with fetch; the answer is shown in place.
document.querySelectorAll('form[data-inquiry]').forEach(f=>{
  const out=f.querySelector('.inquiry-result');const btn=f.querySelector('button[type="submit"]');
  const msg=k=>f.querySelector(`[data-msg="${k}"]`).textContent;
  const lang=document.documentElement.lang;
  f.elements.locale.value=lang.startsWith('zh')?'zh':(lang==='en'||lang==='ko'?lang:'ja');
  f.elements.page.value=location.pathname;
  const show=(text,cls)=>{out.textContent=text;out.className='inquiry-result'+(cls?' '+cls:'')};
  if(new URLSearchParams(location.search).get('inquiry')==='sent'){f.classList.add('is-sent');show(msg('sent'),'ok')}
  else if(new URLSearchParams(location.search).get('inquiry')==='error'){show(msg('invalid'),'ng')}
  f.addEventListener('submit',async e=>{
    e.preventDefault();
    if(btn.disabled)return;
    f.querySelectorAll('.is-invalid').forEach(el=>{el.classList.remove('is-invalid');el.removeAttribute('aria-invalid')});
    show(msg('sending'));btn.disabled=true;
    try{
      const r=await fetch(f.action,{method:'POST',body:new FormData(f),headers:{Accept:'application/json'}});
      const j=await r.json().catch(()=>({}));
      if(r.ok&&j.ok){f.reset();f.classList.add('is-sent');show(msg('sent'),'ok');out.scrollIntoView({block:'center',behavior:'smooth'})}
      else if(r.status===422){
        const bad=(j.fields||[]).map(n=>f.elements[n]).filter(Boolean);
        bad.forEach(el=>{el.classList.add('is-invalid');el.setAttribute('aria-invalid','true')});
        show(msg('invalid'),'ng');if(bad[0])bad[0].focus();
      }else show(msg('error'),'ng');
    }catch(_){show(msg('error'),'ng')}
    finally{btn.disabled=false}
  });
});
