/* Desktop QA polish. Runs after crm.js, premium.js and charts.js. */
(function(){
  'use strict';
  function $$(s,r){return Array.prototype.slice.call((r||document).querySelectorAll(s));}

  /* Money inputs: Indian digit grouping (50,00,000), no ".00". The server strips the commas again. */
  var MONEY='input[name="budget_min"],input[name="budget_max"],input[name="deal_value"],input[name="price"],input[name="bk_amount"],input[name$="[revenue]"],#stage-deal';
  function plain(v){return String(v).replace(/,/g,'').trim();}
  function group(v){
    var m=plain(v).match(/^(\d*)(\.\d*)?$/);
    if(!m)return v; // leave anything unexpected as typed, so it can be corrected
    var int=m[1].replace(/^0+(?=\d)/,''),dec=m[2]||'';
    var last=int.slice(-3),rest=int.slice(0,-3).replace(/\B(?=(\d{2})+(?!\d))/g,',');
    return (rest?rest+',':'')+last+dec;
  }
  function check(i){i.setCustomValidity(/^\d*(\.\d*)?$/.test(plain(i.value))?'':'Enter an amount using digits only.');}
  $$(MONEY).forEach(function(i){
    var v=i.value.replace(/\.0+$/,'');
    i.type='text';i.setAttribute('inputmode','decimal');i.setAttribute('autocomplete','off');
    i.value=group(v);
    i.defaultValue=i.value; // so "unchanged" checks and form reset see the grouped value
    check(i);
    i.addEventListener('input',function(){
      var before=plain(i.value.slice(0,i.selectionStart)).length;
      var next=group(i.value);
      if(next!==i.value){
        i.value=next;
        var pos=0,seen=0;
        while(pos<next.length&&seen<before){if(next.charAt(pos)!==',')seen++;pos++;}
        i.setSelectionRange(pos,pos);
      }
      check(i);
    });
  });

  /* Lead, property and note forms: messages next to the fields, not only the browser bubble. */
  $$('input[name="action"][value="mycrms_save_lead"],input[name="action"][value="mycrms_save_property"],input[name="action"][value="mycrms_add_note"]').forEach(function(action){
    var form=action.form,focused=false;
    var clear=function(f){
      var n=f.parentNode.querySelector('.field-error');
      if(n)n.remove();
      f.removeAttribute('aria-invalid');f.removeAttribute('aria-describedby');
    };
    form.addEventListener('invalid',function(e){
      var f=e.target;e.preventDefault();clear(f);
      var note=document.createElement('span');note.className='field-error';note.id='error-'+f.name;
      note.textContent=f.validity.valueMissing?'This field is required.':f.validationMessage;
      f.insertAdjacentElement('afterend',note);
      f.setAttribute('aria-invalid','true');f.setAttribute('aria-describedby',note.id);f.setAttribute('data-client-error','1');
      if(!focused){focused=true;f.focus();setTimeout(function(){focused=false;},0);}
    },true);
    /* Same phone and budget rules as mycrms_lead_field_errors(), so they show in the same submit as the other errors. */
    var rules=function(){
      ['phone','whatsapp'].forEach(function(name){
        var f=form.elements[name];if(!f)return;
        var v=f.value.trim(),digits=v.replace(/\D+/g,'').length;
        var ok=v===''||(/^\+?[0-9 ()\-.]+$/.test(v)&&digits>=7&&digits<=15);
        f.setCustomValidity(ok?'':'Enter a phone number with 7 to 15 digits. Only digits, spaces, + - . ( ) are allowed.');
      });
      var min=form.elements.budget_min,max=form.elements.budget_max;
      if(!min||!max)return;
      check(max);
      if(max.validity.valid&&Number(plain(min.value))>0&&Number(plain(max.value))>0&&Number(plain(min.value))>Number(plain(max.value))){
        max.setCustomValidity('Maximum budget cannot be less than minimum budget.');
      }
    };
    rules();
    ['input','change'].forEach(function(type){
      form.addEventListener(type,function(){
        rules();
        $$('[data-client-error]',form).forEach(function(f){if(f.validity.valid){clear(f);f.removeAttribute('data-client-error');}});
      });
    });
  });

  /* Pipeline: previous / next stage arrows around the stage list premium.js builds. */
  var board=document.querySelector('.kanban'),chips=document.querySelector('.stage-chips');
  if(board&&chips){
    [['‹','Previous stages',-1],['›','Next stages',1]].forEach(function(d){
      var b=document.createElement('button');b.type='button';b.className='kb-arrow';b.textContent=d[0];
      b.title=d[1];b.setAttribute('aria-label',d[1]);
      b.addEventListener('click',function(){
        var cols=board.querySelectorAll('.kanban-col');
        var step=cols.length>1?cols[1].offsetLeft-cols[0].offsetLeft:board.clientWidth;
        board.scrollBy({left:d[2]*step,behavior:'smooth'});
      });
      if(d[2]<0)chips.insertBefore(b,chips.firstChild);else chips.appendChild(b);
    });
  }
})();

/* An Android WebView (the phone app) cannot print: window.print() does nothing there, so no Print row. */
if(/; wv\)/.test(navigator.userAgent)&&!/MyCRMApp/.test(navigator.userAgent)){
  [].forEach.call(document.querySelectorAll('[data-print]'),function(b){
    var help=b.closest('.lead-more');help=help&&help.querySelector('summary small');
    if(help)help.textContent='Edit, copy and delete';
    (b.closest('.action-row')||b).remove();
  });
}

/* Lead page shortcuts: copy a value, print the page. */
document.addEventListener('click',function(e){
  if(e.target.closest('[data-print]')){window.print();return;}
  var b=e.target.closest('[data-copy-text]');
  if(!b)return;
  var text=b.getAttribute('data-copy-text'),label=b.textContent;
  function done(ok){b.textContent=ok?'Copied':'Copy failed';setTimeout(function(){b.textContent=label;},1500);}
  if(navigator.clipboard&&window.isSecureContext){navigator.clipboard.writeText(text).then(function(){done(true);},function(){done(false);});return;}
  /* Plain http has no clipboard API. */
  var t=document.createElement('textarea');t.value=text;t.style.position='fixed';t.style.opacity='0';document.body.appendChild(t);t.select();
  var ok=false;try{ok=document.execCommand('copy');}catch(x){}
  t.remove();done(ok);
});

/* Skeleton placeholder while the next CRM page loads. */
(function(){
  var content=document.querySelector('.main .content')||document.querySelector('.content');
  if(!content)return;
  var home=document.querySelector('.sidebar a.logo'),timer=null,box=null;
  if(!home)return;
  var base=new URL(home.href).pathname;
  function block(cls,n){var out=[];for(var i=0;i<n;i++)out.push('<div class="sk '+cls+'"></div>');return out.join('');}
  function show(path){
    var rest=path.slice(base.length).replace(/\/$/,'');
    var body=rest===''||rest==='reports'
      ?'<div class="sk-grid">'+block('sk-kpi',4)+'</div><div class="sk-two">'+block('sk-panel',2)+'</div>'
      :/\/(new|edit)$|^settings|^profile|\/\d+$/.test(rest)
        ?'<div class="sk-two">'+block('sk-panel',2)+'</div>'
        :block('sk-filter',1)+block('sk-row',6);
    hide();
    box=document.createElement('div');box.className='sk-screen';box.setAttribute('role','status');
    box.innerHTML='<span class="sr-only">Loading</span><div class="sk sk-title"></div>'+body;
    content.classList.add('is-loading');content.appendChild(box);
    window.scrollTo(0,0);
  }
  function hide(){if(box){box.remove();box=null;}content.classList.remove('is-loading');}
  function later(path){
    clearTimeout(timer);
    timer=setTimeout(function(){show(path);},160);   /* fast pages never flash */
    setTimeout(hide,12000);                          /* never stay stuck */
  }
  /* Bubble phase on window, so anything that cancels the click or submit has already run. */
  window.addEventListener('click',function(e){
    if(e.defaultPrevented||e.button||e.metaKey||e.ctrlKey||e.shiftKey||e.altKey)return;
    var a=e.target.closest&&e.target.closest('a[href]');
    if(!a||a.target||a.hasAttribute('download'))return;
    var url=new URL(a.href,location.href);
    if(url.origin!==location.origin||url.pathname.indexOf(base)!==0||/\.(apk|csv|ics|pdf)$|export|download/i.test(url.pathname+url.search))return;
    if(url.pathname===location.pathname&&url.search===location.search&&url.hash)return;
    later(url.pathname);
  });
  window.addEventListener('submit',function(e){
    var f=e.target;
    if(e.defaultPrevented||f.method!=='get'||f.target||/export|download/i.test(f.getAttribute('action')||''))return;
    later(new URL(f.action,location.href).pathname);
  });
  window.addEventListener('pageshow',function(){clearTimeout(timer);hide();});
  /* "Leave site?" was raised: no skeleton, or "Stay" would leave it over the unsaved form. Read after all listeners ran. */
  window.addEventListener('beforeunload',function(e){setTimeout(function(){if(e.defaultPrevented){clearTimeout(timer);hide();}},0);});
  document.addEventListener('keydown',function(e){if(e.key==='Escape'){clearTimeout(timer);hide();}});
})();

/* Guide: highlight the section being read and keep its link visible in the list. */
(function(){
  var toc=document.querySelector('.guide-toc');
  if(!toc)return;
  var links=[].slice.call(toc.querySelectorAll('a[href^="#"]')),here=null,queued=false;
  function spy(){
    queued=false;
    var line=Math.max(120,toc.getBoundingClientRect().bottom<200?toc.getBoundingClientRect().bottom+40:140),cur=links[0];
    // The list order can differ from the page order, so take the section whose top is closest above the line.
    var best=-Infinity;
    links.forEach(function(a){
      var s=document.getElementById(a.getAttribute('href').slice(1)),top=s?s.getBoundingClientRect().top:Infinity;
      if(top<=line&&top>best){best=top;cur=a;}
    });
    /* The last sections can never reach the top line: at the page end, keep the one that was asked for. */
    if(location.hash&&innerHeight+scrollY>=document.documentElement.scrollHeight-4){
      links.forEach(function(a){
        var s=a.hash===location.hash&&document.getElementById(a.hash.slice(1));
        if(s&&s.getBoundingClientRect().top<innerHeight)cur=a;
      });
    }
    if(!cur||cur===here)return;
    if(here){here.classList.remove('is-here');here.removeAttribute('aria-current');}
    here=cur;cur.classList.add('is-here');cur.setAttribute('aria-current','true');
    // Scroll only the list itself, never the page.
    var t=toc.getBoundingClientRect(),r=cur.getBoundingClientRect();
    if(toc.scrollHeight>toc.clientHeight+4)toc.scrollTop+=r.top-t.top-(toc.clientHeight-r.height)/2;
    if(toc.scrollWidth>toc.clientWidth+4)toc.scrollLeft+=r.left-t.left-(toc.clientWidth-r.width)/2;
  }
  addEventListener('scroll',function(){if(!queued){queued=true;requestAnimationFrame(spy);}},{passive:true});
  addEventListener('resize',spy);
  spy();
})();

/* Guide: every section is a drop-down. Closed ones open from the heading or the section list. */
(function(){
  var body=document.querySelector('.guide-body');
  if(!body)return;
  var toc=document.querySelector('.guide-toc'),items=[];
  [].forEach.call(body.querySelectorAll('section[id]'),function(sec){
    var h=sec.querySelector(':scope > h2');
    if(!h)return;
    var panel=document.createElement('div'),btn=document.createElement('button');
    panel.className='guide-panel';panel.id=sec.id+'-guide-panel'; // "<id>-panel" would clash with #help-panel (Quick help)
    while(h.nextSibling)panel.appendChild(h.nextSibling);
    sec.appendChild(panel);
    btn.type='button';btn.className='guide-head';btn.setAttribute('aria-controls',panel.id);
    while(h.firstChild)btn.appendChild(h.firstChild);
    h.appendChild(btn);
    var item={sec:sec,set:function(open){panel.hidden=!open;btn.setAttribute('aria-expanded',open);sec.classList.toggle('is-closed',!open);}};
    btn.addEventListener('click',function(){item.set(panel.hidden);});
    item.set(false);items.push(item);
  });
  if(!items.length)return;

  /* Keep the section list in the same order as the page. */
  if(toc)items.forEach(function(i){var a=toc.querySelector('a[href="#'+i.sec.id+'"]');if(a)toc.appendChild(a);});

  var all=document.createElement('button');
  all.type='button';all.className='btn btn-ghost guide-all';all.textContent='Open all';
  all.addEventListener('click',function(){
    var open=all.textContent==='Open all';
    items.forEach(function(i){i.set(open);});
    all.textContent=open?'Close all':'Open all';
  });
  body.insertBefore(all,body.firstChild);

  function reveal(hash){
    var t=hash.length>1&&document.getElementById(hash.slice(1));
    if(!t||!body.contains(t))return false;
    items.forEach(function(i){if(i.sec===t||i.sec.contains(t))i.set(true);});
    t.scrollIntoView();
    requestAnimationFrame(function(){dispatchEvent(new Event('scroll'));}); // refresh the highlight even if nothing moved
    return true;
  }
  document.addEventListener('click',function(e){
    var a=e.target.closest&&e.target.closest('a[href^="#"]');
    if(a)setTimeout(function(){reveal(a.getAttribute('href'));},0);
  });
  addEventListener('hashchange',function(){reveal(location.hash);});
  if(!reveal(location.hash))items[0].set(true);
  addEventListener('beforeprint',function(){items.forEach(function(i){i.set(true);});});
})();

/* Global search: say what Enter will do while typing. No lookup, so nothing new is exposed. */
(function(){
  var input=document.getElementById('global-search'),form=input&&input.form;
  if(!form)return;
  var hint=document.createElement('button');
  hint.type='submit';hint.className='search-hint';hint.hidden=true;hint.setAttribute('aria-live','polite');
  form.appendChild(hint);
  function update(){
    var q=input.value.trim();
    hint.hidden=!q||document.activeElement!==input;
    if(q)hint.textContent='Press Enter to search leads for “'+q+'”';
  }
  input.addEventListener('input',update);
  input.addEventListener('focus',update);
  input.addEventListener('keydown',function(e){if(e.key==='Escape')hint.hidden=true;});
  input.addEventListener('blur',function(){setTimeout(function(){if(document.activeElement!==hint)hint.hidden=true;},150);});
  hint.addEventListener('mousedown',function(e){e.preventDefault();}); // keep focus so the click lands
  form.addEventListener('submit',function(){hint.hidden=false;hint.textContent='Searching…';});
  window.addEventListener('pageshow',function(){hint.hidden=true;});
})();

/* Sidebar: bring the current page into view and fade the edge while more sits below. */
(function(){
  var nav=document.querySelector('.sidebar nav');
  if(!nav)return;
  function fade(){nav.classList.toggle('has-more-below',nav.scrollHeight-nav.clientHeight-nav.scrollTop>4);}
  var active=nav.querySelector('.nav-item.active');
  if(active){
    var n=nav.getBoundingClientRect(),a=active.getBoundingClientRect();
    if(a.bottom>n.bottom-28)nav.scrollTop+=a.bottom-n.bottom+28;
  }
  nav.addEventListener('scroll',fade,{passive:true});
  addEventListener('resize',fade);
  var more=nav.querySelector('details.nav-more');
  if(more)more.addEventListener('toggle',fade);
  fade();
})();

/* Add, Edit and Delete buttons: the matching icon in front of the label, also on buttons made later. */
(function(){
  var icons=window.MYCRM_ICONS;
  if(!icons)return;
  function paint(){
    document.querySelectorAll('button.btn,a.btn,summary.btn').forEach(function(b){
      if(b.querySelector('svg'))return;
      var m=/^\s*(?:\+\s*)?(add|new|create|edit|delete|remove)\b/i.exec(b.textContent);
      if(!m)return;
      var word=m[1].toLowerCase(),first=b.firstChild;
      if(first.nodeType===3)first.nodeValue=first.nodeValue.replace(/^\s*\+\s*/,'');
      b.insertAdjacentHTML('afterbegin',icons[word==='edit'?'edit':word==='delete'||word==='remove'?'delete':'add']);
    });
  }
  var due=false;
  new MutationObserver(function(){
    if(due)return;due=true;
    requestAnimationFrame(function(){due=false;paint();});
  }).observe(document.body,{childList:true,subtree:true});
  paint();
})();

/* Assign to: the shared dialog takes the lead of the button that opened it. */
document.addEventListener('click',function(e){
  var b=e.target.closest('.assign-open'),d=b&&document.getElementById('assign-dialog');
  if(!d)return;
  d.querySelector('[name="lead_ids[]"]').value=b.dataset.lead;
  d.querySelector('[data-assign-name]').textContent=b.dataset.name;
});

/* Profile photo: preview at once, with Remove and Undo. The server checks the file again. */
(function(){
  var box=document.querySelector('[data-photo-field]');
  if(!box)return;
  var file=box.querySelector('[type=file]'),remove=box.querySelector('[type=checkbox]'),button=remove.parentNode,
    text=button.querySelector('span'),note=box.querySelector('small'),help=note.textContent,holder=box.querySelector('.photo-now'),
    saved=holder.querySelector('img'),shown=null;
  function draw(){
    if(shown){URL.revokeObjectURL(shown.src);shown.remove();shown=null;}
    var f=file.files[0];
    if(f){shown=document.createElement('img');shown.className='avatar';shown.alt='';shown.src=URL.createObjectURL(f);holder.appendChild(shown);}
    if(saved)saved.hidden=!!f||remove.checked;
    button.hidden=!f&&!saved;
    text.textContent=remove.checked?'Undo':'Remove';
    note.textContent=f?'New photo ready. Press Save Profile to keep it.':remove.checked?'Photo will be removed when you press Save Profile.':help;
  }
  file.addEventListener('change',function(){
    var f=file.files[0],bad=!f?'':!/^image\/(jpeg|png|webp|gif)$/.test(f.type)?'Only JPG, PNG, WebP or GIF images are allowed.':f.size>2097152?'Image is too large. Maximum 2 MB.':'';
    if(bad){file.value='';window.mycrmToast(bad,'error');}
    if(file.files[0])remove.checked=false;
    draw();
  });
  remove.addEventListener('change',function(){
    if(file.files[0]){file.value='';remove.checked=false;} // drops the new photo only
    draw();
  });
  draw();
})();

/* Bell: notifications open in a sheet on phones and a popover on desktop. The list comes from the
   Notifications page, which stays the fallback. Drag, Back and tap outside on phones are in premium.js. */
(function(){
  var bell=document.getElementById('crm-bell'),dialog,body;
  if(!bell||!window.fetch||!window.HTMLDialogElement||location.pathname===bell.pathname)return;
  function build(){
    dialog=document.createElement('dialog');dialog.className='stage-dialog confirm-dialog noti-dialog';dialog.setAttribute('aria-labelledby','noti-title');
    dialog.innerHTML='<div class="noti-head"><h2 id="noti-title">Notifications</h2><button type="button" class="icon-btn" data-dialog-close aria-label="Close notifications">×</button></div><div class="noti-body" aria-live="polite"></div><a class="btn btn-ghost btn-block">See all</a>';
    dialog.querySelector('a').href=bell.href;
    body=dialog.querySelector('.noti-body');
    dialog.addEventListener('click',function(e){
      if(e.target!==dialog||!e.detail)return;
      var r=dialog.getBoundingClientRect();
      if(e.clientY<r.top||e.clientY>r.bottom||e.clientX<r.left||e.clientX>r.right)dialog.close();
    });
    document.body.appendChild(dialog);
  }
  document.addEventListener('click',function(e){
    var a=e.target.closest('a');
    if(!a||a.href!==bell.href||e.ctrlKey||e.metaKey||e.shiftKey||e.altKey||(dialog&&dialog.contains(a)))return;
    e.preventDefault();
    if(a.closest('.more-sheet.open'))document.getElementById('more-nav-button').click();
    if(!dialog)build();
    body.innerHTML='<p class="muted">Loading…</p>';
    dialog.showModal();
    fetch(bell.href,{credentials:'same-origin'}).then(function(r){if(!r.ok)throw 0;return r.text();}).then(function(html){
      var page=new DOMParser().parseFromString(html,'text/html').querySelector('#crm-main .content'),
        list=page.querySelector('section.card'),form=page.querySelector('.page-head form');
      body.textContent='';
      if(form&&list.querySelector('.list-row .badge'))body.appendChild(form);
      while(list.firstChild)body.appendChild(list.firstChild);
    }).catch(function(){if(dialog.open)location.href=bell.href;});
  });
})();
