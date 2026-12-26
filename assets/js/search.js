/* Top search: screens, settings and actions as you type, plus the normal lead search. */
(function(){
  'use strict';
  /* /crm/settings/#tab-webhooks or /crm/profile/#tab-security opens that tab. */
  function openTab(){
    var m=/^#tab-([a-z]+)$/.exec(location.hash);if(!m)return;
    var btn=document.querySelector('[data-tab-button="'+m[1]+'"]');if(btn)btn.click();
  }
  /* Each tab has its own address, so a refresh or a shared link stays on it. */
  var KEEP='mycrm-tab:'+location.pathname;
  document.addEventListener('click',function(e){
    var btn=e.target.closest&&e.target.closest('[data-tab-button]');
    if(btn)history.replaceState(history.state,'',location.pathname+location.search+'#tab-'+btn.getAttribute('data-tab-button'));
  });
  /* Saving reloads the page without the address part: remember the tab for that one load. */
  document.addEventListener('submit',function(){
    try{if(/^#tab-/.test(location.hash))sessionStorage.setItem(KEEP,location.hash);}catch(err){}
  });
  function restoreTab(){
    try{
      var saved=sessionStorage.getItem(KEEP);sessionStorage.removeItem(KEEP);
      if(saved&&!location.hash)history.replaceState(history.state,'',location.pathname+location.search+saved);
    }catch(err){}
    openTab();
  }
  addEventListener('hashchange',openTab);
  if(document.readyState==='complete')restoreTab();else addEventListener('load',restoreTab);

  var node=document.getElementById('gs-data'),input=document.getElementById('global-search'),form=input&&input.form;
  if(!node||!form)return;
  var data;try{data=JSON.parse(node.textContent);}catch(e){return;}

  var canInstall=false;
  addEventListener('beforeinstallprompt',function(){canInstall=true;});
  addEventListener('appinstalled',function(){canInstall=false;});
  /* crm.js shows the install prompt on any click on [data-install-app]. */
  var installBox=document.createElement('div');installBox.style.display='none';
  var installBtn=document.createElement('button');installBtn.type='button';installBtn.setAttribute('data-install-app','');
  installBox.appendChild(installBtn);document.body.appendChild(installBox);

  var list=document.createElement('div');
  list.className='gs-list';list.id='gs-list';list.hidden=true;list.setAttribute('role','listbox');list.setAttribute('aria-label','Search results');
  document.body.appendChild(list);
  document.body.classList.add('gs-on');
  if(!data.leads)document.body.classList.add('gs-noleads');
  input.placeholder=data.leads?'Search leads or settings…':'Search screens and settings…';
  var label=document.querySelector('label[for="global-search"]');if(label)label.textContent='Search';
  input.setAttribute('role','combobox');input.setAttribute('aria-autocomplete','list');input.setAttribute('aria-controls','gs-list');input.setAttribute('aria-expanded','false');input.setAttribute('autocomplete','off');

  var rows=[],active=-1;
  function words(s){return s.toLowerCase().replace(/[^a-z0-9]+/g,' ').trim();}
  function dark(){return document.documentElement.getAttribute('data-theme')==='dark';}
  function title(item){return item.a==='theme'?(dark()?'Light mode':'Dark mode'):item.t;}

  /* Higher is better; 0 is no match. */
  function score(item,q){
    var t=words(title(item)),k=words(item.k),qc=q.replace(/ /g,''),tc=t.replace(/ /g,'');
    if(t===q||tc===qc)return 100;
    if((' '+k+' ').indexOf(' '+q+' ')>-1&&q.length>2)return 55; // a whole synonym, e.g. "facebook"
    if(tc.indexOf(qc)===0)return 60;
    var hay=(' '+t+' '+k+' '+words(item.s)).split(' '),tw=t.split(' ');
    var all=function(src){return q.split(' ').every(function(p){return src.some(function(w){return w.indexOf(p)===0;});});};
    if(all(tw))return 50;
    if(all(hay))return 30;
    if(qc.length>3&&(tc+' '+k.replace(/ /g,'')).indexOf(qc)>-1)return 10;
    return 0;
  }

  function row(tag,icon,text,sub){
    var el=document.createElement(tag);
    el.className='gs-row';el.id='gs-opt-'+rows.length;el.tabIndex=-1;el.setAttribute('role','option');
    if(tag==='button')el.type='button';
    var i=document.createElement('span');i.className='gs-icon';i.innerHTML=data.icons[icon]||'';
    var t=document.createElement('span');t.className='gs-text';t.textContent=text;
    el.appendChild(i);el.appendChild(t);
    if(sub){var s=document.createElement('small');s.textContent=sub;el.appendChild(s);}
    list.appendChild(el);rows.push(el);
    return el;
  }

  /* Build the list after a short pause in typing, not on every key. */
  var wait=0;
  function later(){clearTimeout(wait);wait=setTimeout(render,250);}
  function flush(){if(wait){clearTimeout(wait);render();}}

  function render(){
    wait=0;
    var raw=input.value.trim(),q=words(raw);
    list.textContent='';rows=[];active=-1;
    if(!raw){close();return;}
    if(data.leads){
      row('button','search','Search leads for “'+raw+'”','').addEventListener('click',function(){
        close();
        if(form.requestSubmit)form.requestSubmit();else form.submit();
      });
    }
    var found=!q?[]:data.items.filter(function(it){return it.a!=='install'||canInstall;})
      .filter(function(it){return it.a!=='help'||document.querySelector('[data-open-help]');})
      .map(function(it,n){return {it:it,n:n,s:score(it,q)};})
      .filter(function(m){return m.s>0;})
      .sort(function(a,b){return b.s-a.s||a.n-b.n;}).slice(0,10);
    found.forEach(function(m){
      var it=m.it,el=row(it.a?'button':'a',it.i,title(it),it.s);
      if(it.a){el.addEventListener('click',function(){act(it.a);});}
      else{el.href=it.u;el.addEventListener('click',function(e){
        var to=new URL(el.href,location.href);
        /* Already on that screen and tab: hashchange will not fire. */
        if(to.href===location.href&&to.hash){e.preventDefault();openTab();}
        close();input.blur();
      });}
    });
    if(!rows.length){var none=document.createElement('p');none.className='gs-none';none.textContent='Nothing found';list.appendChild(none);}
    list.hidden=false;input.setAttribute('aria-expanded','true');
    place();
    /* Enter searches leads unless the words clearly name a screen or action. */
    var top=found.length?found[0].s:0,named=(top===100||top===55)&&q.length>2;
    mark(named&&data.leads?1:0);
  }

  function mark(n){
    if(!rows.length){input.removeAttribute('aria-activedescendant');return;}
    active=(n+rows.length)%rows.length;
    rows.forEach(function(r,i){r.classList.toggle('is-active',i===active);r.setAttribute('aria-selected',String(i===active));});
    input.setAttribute('aria-activedescendant',rows[active].id);
    var r=rows[active];
    if(r.offsetTop<list.scrollTop)list.scrollTop=r.offsetTop;
    else if(r.offsetTop+r.offsetHeight>list.scrollTop+list.clientHeight)list.scrollTop=r.offsetTop+r.offsetHeight-list.clientHeight;
  }

  function act(name){
    close();input.value='';input.blur();
    var target=name==='theme'?document.getElementById('theme-toggle'):name==='help'?document.querySelector('[data-open-help]'):installBtn;
    /* Next tick, so this click does not count as a click outside whatever opens. */
    if(name==='install'){if(target)target.click();}
    else setTimeout(function(){if(target)target.click();},0);
  }

  /* Under the field on wide screens, full width under the app bar on phones. */
  function place(){
    if(list.hidden)return;
    var phone=matchMedia('(max-width:768px)').matches,bar=document.querySelector('.topbar');
    var box=(phone&&bar?bar:form).getBoundingClientRect();
    var top=Math.max(0,box.bottom+(phone?0:6));
    var view=window.visualViewport,bottom=view?view.offsetTop+view.height:innerHeight; // keyboard open
    list.style.top=top+'px';
    list.style.left=phone?'0px':box.left+'px';
    list.style.width=phone?'100%':Math.max(box.width,360)+'px';
    list.style.maxHeight=Math.max(132,bottom-top-(phone?0:12))+'px';
  }
  function close(){
    list.hidden=true;input.setAttribute('aria-expanded','false');input.removeAttribute('aria-activedescendant');active=-1;
  }

  input.addEventListener('input',later);
  input.addEventListener('focus',render);
  input.addEventListener('click',function(){if(list.hidden)render();});
  input.addEventListener('keydown',function(e){
    if(e.isComposing)return;
    if(e.key==='Enter'||e.key==='ArrowDown'||e.key==='ArrowUp')flush(); // act on what is typed now
    if(e.key==='Escape'){close();return;}
    if(e.key==='Tab'){close();return;}
    if(e.key==='ArrowDown'||e.key==='ArrowUp'){
      e.preventDefault();
      if(list.hidden)render();else mark(active+(e.key==='ArrowDown'?1:-1));
    }else if(e.key==='Enter'){
      if(!list.hidden&&rows[active]){e.preventDefault();rows[active].click();}
      else if(!data.leads)e.preventDefault();
    }
  });
  form.addEventListener('submit',function(e){if(!data.leads)e.preventDefault();});
  list.addEventListener('mousedown',function(e){e.preventDefault();}); // keep focus (and the phone keyboard) while tapping
  input.addEventListener('blur',function(){clearTimeout(wait);wait=0;setTimeout(function(){if(document.activeElement!==input&&!list.contains(document.activeElement))close();},150);});
  addEventListener('resize',place);
  addEventListener('scroll',place,{passive:true});
  if(window.visualViewport){visualViewport.addEventListener('resize',place);visualViewport.addEventListener('scroll',place);}
  addEventListener('pageshow',close);

  /* "/" jumps to search. */
  document.addEventListener('keydown',function(e){
    if(e.key!=='/'||e.ctrlKey||e.metaKey||e.altKey||e.defaultPrevented)return;
    var t=e.target;
    if(t.isContentEditable||/^(INPUT|TEXTAREA|SELECT)$/.test(t.tagName)||document.querySelector('dialog[open]'))return;
    e.preventDefault();
    var icon=document.querySelector('.appbar-search');
    if(icon&&icon.offsetParent)icon.click();else input.focus();
  });
})();
