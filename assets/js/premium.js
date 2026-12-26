/* MyCRM premium behaviour. Runs after crm.js. */
(function(){
  'use strict';
  var mobile=window.matchMedia('(max-width:768px)');
  function $(s,r){return (r||document).querySelector(s);}
  function $$(s,r){return Array.prototype.slice.call((r||document).querySelectorAll(s));}
  function el(tag,cls,text){var e=document.createElement(tag);if(cls)e.className=cls;if(text!==undefined)e.textContent=text;return e;}

  /* Server success messages become toasts; errors stay inline. */
  $$('.content>.toast-ok').forEach(function(t){
    var region=$('#client-toasts');if(!region)return;
    var n=el('div','client-toast success');n.setAttribute('role','status');
    n.appendChild(el('span','',t.textContent));
    var x=el('button','toast-x','×');x.type='button';x.setAttribute('aria-label','Dismiss');
    x.addEventListener('click',function(){n.remove();});n.appendChild(x);
    region.appendChild(n);t.remove();setTimeout(function(){n.remove();},6000);
  });

  /* A help icon inside a label would take the label: clicking the text opened the tip and the field had no name. */
  $$('label>.hlp').forEach(function(h,n){
    var label=h.parentNode,i=$('input:not([type="hidden"]),select,textarea',label);
    if(!i)return;
    if(!i.id)i.id='field-'+n;
    label.htmlFor=i.id;
    var t=label.firstChild&&label.firstChild.nodeType===3?label.firstChild.nodeValue.replace(/\*/g,'').trim():'';
    if(t)i.setAttribute('aria-label',t);
  });

  /* Accessible names for controls that only have a placeholder or a first option. */
  var NAMES={from:'From date',to:'To date',month:'Month',preset:'Date range',q:'Search',disposition:'Disposition',direction:'Direction',recording:'Recording',role:'Role',team_id:'Team',designation:'Designation',assign_to:'Assign to',assigned:'Assigned user',caller:'Caller',team:'Team',user_id:'User',source:'Source',status:'Status'};
  $$('input,select,textarea').forEach(function(i){
    if(i.type==='hidden'||i.type==='submit'||(i.labels&&i.labels.length)||i.getAttribute('aria-label')||i.getAttribute('aria-labelledby'))return;
    var name=i.getAttribute('name')||'',text='';
    var m=name.match(/^(team_)?targets\[\d+\]\[(\w+)\]$/),cell=i.closest('tr');
    if(m&&cell){var who=$('strong',cell);text=(who?who.textContent+' ':'')+m[2].replace(/_/g,' ')+' target';}
    else text=NAMES[name]||i.getAttribute('placeholder')||name.replace(/\[\]$/,'').replace(/[_\[\]]+/g,' ').trim()||(i.options&&i.options[0]&&i.options[0].text)||'';
    if(text)i.setAttribute('aria-label',text);
  });

  /* Phone keypads for number and telephone fields. */
  $$('input[type="number"]:not([inputmode])').forEach(function(i){var s=i.getAttribute('step');i.setAttribute('inputmode',s&&(s==='any'||s.indexOf('.')>-1)?'decimal':'numeric');});
  $$('input[name="phone"]:not([inputmode]),input[name="whatsapp"]:not([inputmode])').forEach(function(i){i.setAttribute('inputmode','tel');});

  /* Delete actions share one colour. */
  $$('button.btn').forEach(function(b){if(/^\s*delete\b/i.test(b.textContent))b.classList.add('btn-danger');});

  /* Buttons that cannot do anything yet are disabled. */
  var readAll=$('input[name="action"][value="mycrms_mark_notifications_read"]');
  if(readAll&&!$('.topbar .top-actions .badge')){var rb=$('button[type="submit"]',readAll.form);if(rb)rb.disabled=true;}
  $$('input[type="file"][required]').forEach(function(f){
    var b=f.form&&$('button[type="submit"]',f.form);if(!b)return;
    function sync(){b.disabled=!(f.files&&f.files.length);}
    f.addEventListener('change',sync);
    if(f.closest('.drop-zone'))f.closest('.drop-zone').addEventListener('drop',function(){setTimeout(sync,0);});
    sync();
  });

  /* Select all (table header and phone row) drives the existing bulk-bar checkbox. */
  var master=$('#select-all');
  if(master){
    var boxes=[];
    var head=$('.select-all-head');if(head)boxes.push(head);
    var wrap=$('#bulk-form .table-wrap');
    if(wrap){var row=el('label','mobile-select-all'),mc=el('input');mc.type='checkbox';row.appendChild(mc);row.appendChild(document.createTextNode('Select all on this page'));wrap.parentNode.insertBefore(row,wrap);boxes.push(mc);}
    /* Phone select mode: checkboxes and the bulk bar stay hidden until asked for. */
    var bulk=$('#bulk-form');
    if(bulk){
      var pick=el('button','btn btn-ghost select-toggle','Select');pick.type='button';pick.setAttribute('aria-pressed','false');
      bulk.classList.add('can-select');bulk.insertBefore(pick,bulk.querySelector('.bulk-bar'));
      pick.addEventListener('click',function(){
        var on=bulk.classList.toggle('selecting');
        pick.textContent=on?'Cancel selection':'Select';pick.setAttribute('aria-pressed',String(on));
        if(!on){master.checked=false;master.dispatchEvent(new Event('change',{bubbles:true}));$$('.lead-check').forEach(function(c){c.checked=false;c.dispatchEvent(new Event('change',{bubbles:true}));});}
      });
    }
    var sync=function(){
      var all=$$('.lead-check'),n=all.filter(function(c){return c.checked;}).length;
      boxes.concat(master).forEach(function(b){b.checked=n>0&&n===all.length;b.indeterminate=n>0&&n<all.length;});
    };
    boxes.forEach(function(b){b.addEventListener('change',function(){master.checked=b.checked;master.dispatchEvent(new Event('change',{bubbles:true}));sync();});});
    master.addEventListener('change',sync);
    $$('.lead-check').forEach(function(c){c.addEventListener('change',sync);});
  }

  /* Lead score explanation: tap or click. Thresholds mirror mycrms_lead_score(). */
  var pop=null,anchor=null;
  function closeScore(){if(!pop)return;pop.remove();pop=null;if(anchor)anchor.setAttribute('aria-expanded','false');anchor=null;}
  document.addEventListener('click',function(e){
    var b=e.target.closest('button.temp');
    if(!b){if(pop&&!e.target.closest('#score-pop'))closeScore();return;}
    e.preventDefault();e.stopPropagation();
    var same=anchor===b;closeScore();if(same)return;
    anchor=b;b.setAttribute('aria-expanded','true');
    var score=parseInt(b.getAttribute('data-score'),10)||0;
    pop=el('div');pop.id='score-pop';pop.setAttribute('role','status');
    pop.appendChild(el('strong','',b.textContent.split(' · ')[0]+' lead: '+score+' / 100'));
    var bar=el('div','score-bar'),fill=el('i');fill.style.width=score+'%';bar.appendChild(fill);pop.appendChild(bar);
    var ul=el('ul');(b.getAttribute('data-why')||'').split(', ').forEach(function(w){if(w)ul.appendChild(el('li','',w));});pop.appendChild(ul);
    pop.appendChild(el('p','','Hot: 65 or more. Warm: 35 to 64. Cold: under 35. The score is capped between 0 and 100.'));
    document.body.appendChild(pop);
    var r=b.getBoundingClientRect(),w=pop.offsetWidth,h=pop.offsetHeight;
    pop.style.left=Math.max(12,Math.min(r.left+r.width/2-w/2,innerWidth-w-12))+'px';
    var top=r.bottom+8;if(top+h>innerHeight-12)top=Math.max(12,r.top-h-8);
    pop.style.top=top+'px';
  },true);
  addEventListener('scroll',closeScore,{passive:true});addEventListener('resize',closeScore);

  /* Quick help from the More sheet. */
  var helpBtn=$('[data-open-help]');
  if(helpBtn)helpBtn.addEventListener('click',function(e){
    e.stopPropagation();
    var sheet=$('#more-sheet'),more=$('#more-nav-button'),fab=$('#help-fab');
    sheet.classList.remove('open');more.setAttribute('aria-expanded','false');
    if(fab)fab.click();
  });

  /* Filter bottom sheet with an active-filter count. */
  var backdrop=null,openForm=null,opener=null;
  function closeSheet(){
    if(!openForm)return;
    openForm.classList.remove('open');backdrop.hidden=true;document.body.classList.remove('sheet-open');
    if(opener){opener.setAttribute('aria-expanded','false');opener.focus();}
    openForm=null;
  }
  $$('.filter-toggle').forEach(function(old){
    var form=old.nextElementSibling;if(!form||!form.classList.contains('is-collapsible'))return;
    form.hidden=false;
    if(form.closest('.page-head')){old.remove();return;}
    var params=new URLSearchParams(location.search),n=0;
    params.forEach(function(v,k){if(v&&k!=='sort'&&k!=='paged'&&k!=='page'&&form.elements.namedItem(k)&&form.elements.namedItem(k).type!=='hidden')n++;});
    var btn=el('button','btn btn-ghost filter-toggle');btn.type='button';btn.setAttribute('aria-expanded','false');
    btn.appendChild(el('span','','Filters'));if(n)btn.appendChild(el('b','filter-count',String(n)));
    old.parentNode.replaceChild(btn,old);
    form.classList.add('is-sheet');
    var head=el('div','sheet-head');head.appendChild(el('span','','Filters'));
    var x=el('button','icon-btn','×');x.type='button';x.setAttribute('aria-label','Close filters');x.addEventListener('click',closeSheet);
    head.appendChild(x);form.insertBefore(head,form.firstChild);
    if(!backdrop){backdrop=el('div','sheet-backdrop');backdrop.hidden=true;backdrop.addEventListener('click',closeSheet);document.body.appendChild(backdrop);}
    form.parentNode.insertBefore(backdrop,form);
    btn.addEventListener('click',function(){
      openForm=form;opener=btn;form.parentNode.insertBefore(backdrop,form);
      form.classList.add('open');backdrop.hidden=false;document.body.classList.add('sheet-open');btn.setAttribute('aria-expanded','true');
      setTimeout(function(){x.focus();},260);
    });
  });
  document.addEventListener('keydown',function(e){if(e.key==='Escape'){closeSheet();closeScore();}});
  mobile.addEventListener&&mobile.addEventListener('change',function(){if(!mobile.matches)closeSheet();});

  /* Phones: Filters and Select share one row. */
  var pickBtn=$('#bulk-form .select-toggle'),filterBtn=$('button.filter-toggle');
  if(pickBtn&&filterBtn&&mobile.matches){
    var tools=el('div','list-tools');filterBtn.parentNode.insertBefore(tools,filterBtn);
    tools.appendChild(filterBtn);tools.appendChild(pickBtn);
  }

  /* The Add button steps aside while scrolling down, and whenever it would sit on a chart or a control. */
  var fab=$('.fab');
  if(fab){
    var lastY=window.scrollY,down=false,queued=false;
    var place=function(){
      queued=false;
      var y=window.scrollY;
      if(Math.abs(y-lastY)>4){down=y>lastY&&y>80;lastY=y;}
      var w=window.innerWidth,h=window.innerHeight,box={l:w-72,r:w-16,t:h-132,b:h-76};
      var covers=$$('.mc-funnel,.mc-bars,.content .cal-card,.content .row-actions .badge,.content .btn,.content summary,.content audio,.content button.temp,.content input,.content select,.content textarea').some(function(c){var r=c.getBoundingClientRect();return r.right>box.l&&r.left<box.r&&r.bottom>box.t&&r.top<box.b;});
      fab.classList.toggle('is-away',mobile.matches&&(down||covers));
    };
    var queue=function(){if(!queued){queued=true;requestAnimationFrame(place);}};
    addEventListener('scroll',queue,{passive:true});addEventListener('resize',queue);place();
    /* Again once later blocks (pipeline buttons) are built, and after a drop-down opens. */
    addEventListener('load',queue);document.addEventListener('click',queue);queue();
  }

  /* A focused field must not stay under the sticky Save bar. */
  document.addEventListener('focusin',function(e){
    var f=e.target;
    if(!mobile.matches||!f.matches||!f.matches('input,select,textarea'))return;
    var form=f.closest('form'),bar=form&&$('.form-actions,.sticky-save',form);
    if(!bar||bar.contains(f)||getComputedStyle(bar).position!=='sticky')return;
    requestAnimationFrame(function(){
      var hidden=f.getBoundingClientRect().bottom-bar.getBoundingClientRect().top;
      if(hidden>0)window.scrollBy(0,hidden+12);
    });
  });

  /* Disabled-looking WhatsApp button: say why instead of doing nothing. */
  document.addEventListener('click',function(e){
    var b=e.target.closest&&e.target.closest('[data-wa-why]');
    if(b&&window.mycrmToast)window.mycrmToast(b.getAttribute('data-wa-why'));
  });

  /* Fade the right edge of sideways chip rows until scrolled to the end. */
  var fades=function(){
    $$('.stage-chips,.tabs,.guide-toc').forEach(function(r){
      r.classList.toggle('has-more-right',r.scrollWidth-r.clientWidth-r.scrollLeft>4);
    });
  };
  document.addEventListener('scroll',function(e){if(e.target!==document)fades();},true);
  document.addEventListener('click',function(){setTimeout(fades,0);});
  addEventListener('resize',fades);addEventListener('load',fades);setTimeout(fades,0);

  /* Pipeline: stage chips and a Move-to-stage sheet. */
  var board=$('.kanban');
  if(board){
    var cols=$$('.kanban-col',board),chips=el('div','stage-chips');chips.setAttribute('role','navigation');chips.setAttribute('aria-label','Pipeline stages');
    var label=function(c){var h=$('h3',c);return h&&h.firstChild?h.firstChild.textContent.trim():c.getAttribute('data-stage');};
    var count=function(c){return $$('.kanban-card',c).length;};
    var totals=cols.map(function(c){var s=$('h3 span',c);return s?parseInt(s.textContent,10)||0:count(c);}),seen=cols.map(count);
    var buttons=cols.map(function(c,i){
      var b=el('button','',label(c)+' '+totals[i]);b.type='button';
      b.addEventListener('click',function(){board.scrollTo({left:c.offsetLeft-cols[0].offsetLeft,behavior:'smooth'});});
      chips.appendChild(b);return b;
    });
    board.parentNode.insertBefore(chips,board);
    var current=-1;
    var mark=function(){
      var step=cols.length>1?cols[1].offsetLeft-cols[0].offsetLeft:board.clientWidth; // one column: full width on phones, a fraction on desktop
      var i=Math.max(0,Math.min(cols.length-1,Math.round(board.scrollLeft/(step||1))));
      if(i===current)return;current=i;
      buttons.forEach(function(b,j){if(j===i)b.setAttribute('aria-current','true');else b.removeAttribute('aria-current');});
      chips.scrollTo({left:buttons[i].offsetLeft-chips.offsetLeft-chips.clientWidth/2+buttons[i].offsetWidth/2,behavior:'smooth'});
    };
    board.addEventListener('scroll',function(){requestAnimationFrame(mark);},{passive:true});mark();
    if(mobile.matches){
      var first=totals.findIndex(function(t){return t>0;});
      if(first>0)board.scrollLeft=cols[first].offsetLeft-cols[0].offsetLeft;
    }
    new MutationObserver(function(){
      cols.forEach(function(c,i){var n=count(c);if(n!==seen[i]){totals[i]+=n-seen[i];seen[i]=n;buttons[i].textContent=label(c)+' '+totals[i];var s=$('h3 span',c);if(s&&s.textContent!==String(totals[i]))s.textContent=totals[i];}});
    }).observe(board,{childList:true,subtree:true});

    var allowed={};$$('.stage-move option',board).forEach(function(o){if(o.value)allowed[o.value]=o.textContent;});
    var sheet=el('dialog','stage-dialog move-sheet');sheet.setAttribute('aria-labelledby','move-title');
    var title=el('h2','','Move to stage');title.id='move-title';sheet.appendChild(title);
    var list=el('div','move-list');sheet.appendChild(list);
    var cancel=el('button','btn btn-ghost btn-block','Cancel');cancel.type='button';cancel.addEventListener('click',function(){sheet.close();});sheet.appendChild(cancel);
    document.body.appendChild(sheet);
    $$('.kanban-card',board).forEach(function(card){
      var select=$('.stage-move',card);if(!select)return;
      var b=el('button','btn btn-ghost move-open','Move to stage');b.type='button';
      b.addEventListener('click',function(){
        list.textContent='';
        var here=card.closest('.kanban-col').getAttribute('data-stage');
        cols.forEach(function(c){
          var key=c.getAttribute('data-stage');if(key===here||!allowed[key])return;
          var o=el('button','btn btn-ghost',allowed[key]);o.type='button';
          o.addEventListener('click',function(){
            sheet.close();
            if(!$('option[value="'+key+'"]',select)){var opt=el('option','',allowed[key]);opt.value=key;select.appendChild(opt);}
            select.value=key;select.dispatchEvent(new Event('change',{bubbles:true}));
          });
          list.appendChild(o);
        });
        if(sheet.showModal)sheet.showModal();
      });
      card.appendChild(b);
    });
  }

  /* App bar: page title, search behind an icon, theme switch moved into More. */
  var topbar=$('.topbar');
  if(topbar){
    var icon=function(d){var s=document.createElementNS('http://www.w3.org/2000/svg','svg');s.setAttribute('class','icon');s.setAttribute('viewBox','0 0 24 24');s.setAttribute('aria-hidden','true');var p=document.createElementNS(s.namespaceURI,'path');p.setAttribute('d',d);s.appendChild(p);return s;};
    var pageName=document.title.split(' — ')[0];
    var form=$('.top-search',topbar),actionsBar=$('.top-actions',topbar),input=$('#global-search');
    if(form&&actionsBar&&input){
      var barTitle=el('div','appbar-title',pageName),barText=$('.appbar-text',topbar);
      if(barText)barText.appendChild(barTitle);else topbar.insertBefore(barTitle,form);
      var find=el('button','icon-btn appbar-search');find.type='button';find.setAttribute('aria-label','Search leads');find.setAttribute('aria-expanded','false');
      find.appendChild(icon('M11 4a7 7 0 1 0 0 14 7 7 0 0 0 0-14zM21 21l-4.3-4.3'));
      actionsBar.insertBefore(find,actionsBar.firstChild);
      var searching=function(on){topbar.classList.toggle('searching',on);find.setAttribute('aria-expanded',String(on));if(on)input.focus();};
      find.addEventListener('click',function(){searching(true);});
      input.addEventListener('keydown',function(e){if(e.key==='Escape'){searching(false);find.focus();}});
      input.addEventListener('blur',function(){if(!input.value)searching(false);});
      /* Opening More ends the search, so the bar is normal again when the sheet closes. */
      var moreNav=$('#more-nav-button');
      if(moreNav)moreNav.addEventListener('click',function(){if(topbar.classList.contains('searching')){input.value='';input.blur();searching(false);}});
      topbar.classList.add('is-app');
      var plain=function(t){return t.toLowerCase().replace(/[^a-z]/g,'');};
      var h1=$('.content h1');
      if(h1&&h1.firstChild&&plain(h1.firstChild.textContent)===plain(pageName))h1.classList.add('is-barred');
    }
    var sheetNav=$('#more-sheet'),toggle=$('#theme-toggle');
    /* Account menu in the app bar: same switch as the theme button, named for what it will do. */
    var themeItem=$('[data-theme-menu]');
    if(themeItem&&toggle){
      var themeText=themeItem.lastChild;
      var nameTheme=function(){themeText.textContent=document.documentElement.getAttribute('data-theme')==='dark'?'Light mode':'Dark mode';};
      nameTheme();new MutationObserver(nameTheme).observe(document.documentElement,{attributes:true,attributeFilter:['data-theme']});
      themeItem.addEventListener('click',function(){toggle.click();});
    }
    if(sheetNav&&toggle){
      var tile=el('button','theme-tile');tile.type='button';
      tile.appendChild(icon('M21 12.8A9 9 0 1 1 11.2 3 7 7 0 0 0 21 12.8z'));
      tile.appendChild(el('span','','Light / Dark'));
      tile.addEventListener('click',function(){toggle.click();});
      sheetNav.insertBefore(tile,sheetNav.lastElementChild);
    }
    /* Installed app: status bar follows the app bar colour. */
    var meta=$('meta[name="theme-color"]');
    if(meta){
      var original=meta.content;
      var paint=function(){meta.content=mobile.matches?(getComputedStyle(document.documentElement).getPropertyValue('--surface').trim()||original):original;};
      paint();new MutationObserver(paint).observe(document.documentElement,{attributes:true,attributeFilter:['data-theme']});
      mobile.addEventListener&&mobile.addEventListener('change',paint);
    }
  }

  /* Name table cells after their column so phone cards can order them. */
  var slug=function(t){return t.replace(/\?/g,'').trim().toLowerCase().replace(/[^a-z]+/g,'-').replace(/^-|-$/g,'');};
  $$('.content table.table').forEach(function(table){
    var heads=$$('thead th',table).map(function(th){var c=th.cloneNode(true);$$('.hlp',c).forEach(function(h){h.remove();});return slug(c.textContent);});
    var first=heads.filter(Boolean)[0];if(!first)return;
    table.classList.add('t-'+first);
    $$('tbody tr',table).forEach(function(tr){Array.prototype.forEach.call(tr.children,function(td,i){if(heads[i])td.classList.add('c-'+heads[i]);});});
  });
  /* Phones: no one-tap call for a contact who opted out (the CSS rule is phone-only). */
  $$('.content .table tbody tr,.content .list-row').forEach(function(row){
    if($$('.badge',row).some(function(b){return /opted out/i.test(b.textContent);}))row.classList.add('is-opted-out');
  });

  /* Lead detail: action groups become accordions on phones. */
  if($('.lead-actionbar'))document.body.classList.add('has-actionbar');
  var actions=$('.actions-card');
  if(actions&&mobile.matches&&$('form',actions)){
    var wrapUp=function(title,nodes,open){
      var d=el('details','acc'),s=el('summary','',title);d.appendChild(s);
      nodes[0].parentNode.insertBefore(d,nodes[0]);
      nodes.forEach(function(n){d.appendChild(n);});d.open=!!open;return d;
    };
    Array.prototype.slice.call(actions.children).forEach(function(node){
      if(node.parentNode!==actions)return;
      if(node.tagName==='FORM'&&node.firstElementChild&&node.firstElementChild.tagName==='H3'){
        var h=node.firstElementChild;
        var t=h.firstChild?h.firstChild.textContent.trim():'Action';
        wrapUp(t,[node],node.id==='quick-log');
        /* Keep the help button reachable inside the panel. */
        if($('.hlp',h)){h.firstChild.textContent='About this';}else h.remove();
      }else if(node.tagName==='H3'){
        var group=[node],next=node.nextElementSibling;
        while(next&&next.tagName!=='HR'&&next.tagName!=='H3'&&!(next.tagName==='FORM'&&next.firstElementChild&&next.firstElementChild.tagName==='H3')&&!next.classList.contains('lead-actionbar')){group.push(next);next=next.nextElementSibling;}
        wrapUp(node.firstChild?node.firstChild.textContent.trim():'Action',group,false);node.remove();
      }
    });
    $$('[data-log]').forEach(function(a){a.addEventListener('click',function(){var d=$('#quick-log')&&$('#quick-log').closest('details');if(d)d.open=true;},true);});
  }
})();

/* Team page: dialogs and client-side table filters. */
(function(){
  document.addEventListener('click',function(e){
    var open=e.target.closest('[data-dialog-open]');
    if(open){var d=document.getElementById(open.dataset.dialogOpen);if(d&&d.showModal)d.showModal();return;}
    var close=e.target.closest('[data-dialog-close]');
    if(close){var c=close.closest('dialog');if(c)c.close();}
  });
  var auto=document.querySelector('dialog[data-dialog-auto]');
  if(auto&&auto.showModal)auto.showModal();
  var bar=document.querySelector('[data-team-filters]');
  if(!bar)return;
  var q=bar.querySelector('[data-filter="q"]');
  function val(n){var el=bar.querySelector('[name="'+n+'"]');return el?el.value:'';}
  function apply(){
    var text=q.value.trim().toLowerCase(),role=val('f_role'),team=val('f_team'),status=val('f_status'),shown=0;
    document.querySelectorAll('#team-table tbody tr').forEach(function(tr){
      var hay=(tr.cells[0].textContent+' '+tr.cells[1].textContent).toLowerCase();
      var ok=hay.indexOf(text)>-1&&(!role||tr.dataset.role===role)&&(!team||tr.dataset.team===team)&&(!status||tr.dataset.status===status);
      tr.hidden=!ok;if(ok)shown++;
    });
    document.querySelector('[data-team-count]').textContent=shown;
    document.querySelector('[data-team-empty]').hidden=shown>0;
  }
  var wait=0;
  bar.addEventListener('input',function(){clearTimeout(wait);wait=setTimeout(apply,250);});
  bar.addEventListener('change',apply);
  bar.querySelector('[data-filter-reset]').addEventListener('click',function(){
    q.value='';
    bar.querySelectorAll('select').forEach(function(s){s.value='';s.dispatchEvent(new Event('change',{bubbles:true}));});
    apply();
  });
})();

/* Phones: a light vibration on tab and add-button taps, where the device supports it. */
document.addEventListener('click',function(e){
  if(navigator.vibrate&&window.matchMedia('(max-width:900px)').matches&&e.target.closest('.bottom-nav a,.bottom-nav button,.fab'))navigator.vibrate(8);
});

/* Phones: drag a sheet down to close it, or tap outside a small dialog. */
(function(){
  var phone=window.matchMedia('(max-width:900px)');
  /* [sheet selector, how to close it] — each uses the sheet's own close control, so its state stays right. */
  var SHEETS=[
    ['.more-sheet.open',function(){var b=document.getElementById('more-nav-button');if(b)b.click();}],
    ['.filters.is-sheet.open',function(s){var b=s.querySelector('.sheet-head button');if(b)b.click();}],
    ['dialog[open]',function(s){s.close('cancel');}],
    ['#help-panel:not([hidden])',function(){var b=document.getElementById('help-close');if(b)b.click();}],
    ['.sheet-on',function(s){var b=s.querySelector('.wf-sheet-head button');if(b)b.click();}]
  ];
  /* Android Back (and the browser's) closes the open sheet: an open sheet adds one history entry.
     Closing it another way leaves the entry in place; Back then passes straight over it. Nothing here
     calls history.back() on close, so a sheet that closes while submitting never cancels the navigation. */
  var onSheetEntry=!!(history.state&&history.state.mycrmSheet);
  function openSheet(){
    /* Topmost first: a dialog sits above everything, the More sheet below the rest. */
    var order=[2,3,4,1,0];
    for(var i=0;i<order.length;i++){
      var sheet=SHEETS[order[i]],s=document.querySelector(sheet[0]);
      if(s)return {el:s,close:sheet[1]};
    }
    return null;
  }
  function mark(){
    if(!phone.matches||onSheetEntry||!openSheet())return;
    history.replaceState(Object.assign({},history.state,{mycrmBase:1}),'');
    history.pushState({mycrmSheet:1},'');
    onSheetEntry=true;
  }
  new MutationObserver(mark).observe(document.body,{subtree:true,attributes:true,attributeFilter:['class','open','hidden']});
  mark();
  window.addEventListener('popstate',function(e){
    var left=onSheetEntry;
    onSheetEntry=!!(e.state&&e.state.mycrmSheet);
    if(!left||!(e.state&&e.state.mycrmBase))return;
    var hit=openSheet();
    if(hit)hit.close(hit.el);else history.back();
  });
  var drag=null;
  function find(target){
    for(var i=0;i<SHEETS.length;i++){var s=target.closest(SHEETS[i][0]);if(s)return {el:s,close:SHEETS[i][1]};}
    return null;
  }
  /* A list scrolled part-way must scroll back up first, not close the sheet. */
  function atTop(node,sheet){
    for(;node&&node!==sheet.parentNode;node=node.parentElement){if(node.scrollTop>0)return false;}
    return true;
  }
  document.addEventListener('touchstart',function(e){
    drag=null;
    if(!phone.matches||e.touches.length!==1||e.target.closest('input,textarea,select,[type="range"],audio'))return;
    var hit=find(e.target);
    if(!hit||!atTop(e.target,hit.el))return;
    var t=e.touches[0];
    drag={el:hit.el,close:hit.close,x:t.clientX,y:t.clientY,dy:0,on:false,at:Date.now()};
  },{passive:true});
  document.addEventListener('touchmove',function(e){
    if(!drag)return;
    var t=e.touches[0],dy=t.clientY-drag.y,dx=t.clientX-drag.x;
    if(!drag.on){
      if(Math.abs(dx)<8&&Math.abs(dy)<8)return;
      if(dy<=0||Math.abs(dx)>dy){drag=null;return;}
      drag.on=true;drag.el.style.transition='none';drag.el.style.animation='none';
    }
    drag.dy=Math.max(0,dy);
    drag.el.style.transform='translateY('+drag.dy+'px)';
    if(e.cancelable)e.preventDefault();
  },{passive:false});
  function end(){
    var d=drag;drag=null;
    if(!d||!d.on)return;
    var far=d.dy>Math.min(120,d.el.offsetHeight*0.3),flick=d.dy>40&&d.dy/(Date.now()-d.at)>0.5;
    d.el.style.transition='transform .18s ease';
    d.el.style.transform=far||flick?'translateY(100%)':'translateY(0)';
    setTimeout(function(){
      if(far||flick)d.close(d.el);
      d.el.style.transition='';d.el.style.transform='';d.el.style.animation='';
    },190);
  }
  document.addEventListener('touchend',end);
  document.addEventListener('touchcancel',end);
  /* Mouse (narrow window, laptop): sheets drag by their header, matching the hand cursor. */
  var GRIPS='.more-sheet,.help-head,.sheet-head,.wf-sheet-head,dialog[open] h2';
  document.addEventListener('mousedown',function(e){
    if(!phone.matches||e.button!==0||!e.target.closest(GRIPS)||e.target.closest('a,button,input,select,textarea'))return;
    var hit=find(e.target);
    if(!hit||!atTop(e.target,hit.el))return;
    drag={el:hit.el,close:hit.close,x:e.clientX,y:e.clientY,dy:0,on:false,at:Date.now()};
    e.preventDefault();
  });
  document.addEventListener('mousemove',function(e){
    if(!drag)return;
    var dy=e.clientY-drag.y;
    if(!drag.on){if(dy<8)return;drag.on=true;drag.el.style.transition='none';drag.el.style.animation='none';}
    drag.dy=Math.max(0,dy);drag.el.style.transform='translateY('+drag.dy+'px)';
  });
  document.addEventListener('mouseup',end);
  document.addEventListener('click',function(e){
    var d=e.target;
    if(!phone.matches||d.tagName!=='DIALOG'||!d.open||!e.detail)return;
    var r=d.getBoundingClientRect();
    if(e.clientY<r.top||e.clientY>r.bottom||e.clientX<r.left||e.clientX>r.right)d.close('cancel');
  });
})();
