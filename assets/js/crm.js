(function(){

  window.mycrmToast=function(message,type){
    var region=document.getElementById('client-toasts');
    if(!region){region=document.createElement('div');region.id='client-toasts';region.className='client-toasts';
      region.setAttribute('aria-live','polite');document.body.appendChild(region);}
    var el=document.createElement('div');el.className='client-toast'+(type==='error'?' error':'');
    el.setAttribute('role',type==='error'?'alert':'status');el.textContent=message;region.appendChild(el);
    if(type!=='error'){setTimeout(function(){el.remove();},5200);return;}
    // Errors stay until dismissed. A repeat of the same message replaces the old one instead of stacking.
    region.querySelectorAll('.client-toast.error').forEach(function(t){if(t!==el&&t.getAttribute('data-msg')===String(message))t.remove();});
    el.setAttribute('data-msg',message);
    var x=document.createElement('button');x.type='button';x.className='toast-x';x.textContent='×';x.setAttribute('aria-label','Dismiss');
    x.addEventListener('click',function(){el.remove();});el.appendChild(x);
  };
  function toast(message,type){window.mycrmToast(message,type);}

  document.querySelectorAll('form').forEach(function(form){
    if(form.querySelector('input[name="action"][value="mycrms_save_settings"]')){
      form.dataset.initial=Array.from(form.elements).map(function(el){
        return (el.type==='checkbox'||el.type==='radio')?(el.checked?'1':'0'):el.value;}).join('\u0001');
      var n0=document.getElementById('unsaved-note');if(n0)n0.hidden=true;
    }
    form.addEventListener('submit',function(e){
      // Lock the button that was pressed, not the first one in the form.
      var btn=e.submitter||form.querySelector('button[type="submit"],input[type="submit"]');
      // A download leaves the page open, so its button must stay usable.
      var act=form.querySelector('input[name="action"]');
      var download=btn&&/export|download/i.test([btn.name,btn.value,btn.getAttribute('formaction'),act&&act.value].join(' '));
      if(btn&&!download&&!form.hasAttribute('data-no-loading')){
        setTimeout(function(){ if(e.defaultPrevented) return; btn.classList.add('is-loading');btn.disabled=true; },0); // skip when a confirm() or validation cancelled the submit
      }
    });
    window.addEventListener('pageshow',function(ev){ if(ev.persisted){form.querySelectorAll('button.is-loading').forEach(function(b){b.classList.remove('is-loading');b.disabled=false;});} });
    form.addEventListener('input',function(e){if(!e.isTrusted)return;
      // Search/filter forms, dialogs and the bulk row selection hold nothing to lose.
      if(form.method==='get'||form.method==='dialog'||form.id==='bulk-form')return;
      var note=document.getElementById('unsaved-note');
      var isSettings=!!form.querySelector('input[name="action"][value="mycrms_save_settings"]');
      if(isSettings&&note){
        if(form.dataset.initial===undefined){
          form.dataset.initial=Array.from(form.elements).map(function(el){
            return (el.type==='checkbox'||el.type==='radio')?(el.checked?'1':'0'):el.value;}).join('\u0001');
        }
        var now=Array.from(form.elements).map(function(el){
          return (el.type==='checkbox'||el.type==='radio')?(el.checked?'1':'0'):el.value;}).join('\u0001');
        var dirty=now!==form.dataset.initial;
        if(dirty){form.dataset.dirty='1';}else{delete form.dataset.dirty;}
        note.hidden=!dirty;
      }else{form.dataset.dirty='1';}});
  });
  window.addEventListener('beforeunload',function(e){
    if(document.querySelector('form[data-dirty="1"]')){
      e.preventDefault();e.returnValue='';
      // "Stay" keeps the page: the pressed button must not remain disabled. Timers resume after the prompt closes.
      setTimeout(function(){document.querySelectorAll('button.is-loading,input.is-loading').forEach(function(b){b.classList.remove('is-loading');b.disabled=false;});},100);
    }
  });
  // Saving a form must not warn about its own changes. Runs last, so a cancelled submit stays dirty.
  window.addEventListener('submit',function(e){if(!e.defaultPrevented)delete e.target.dataset.dirty;});

  // Plain http has no clipboard API, and password fields cannot be copied from directly.
  window.mycrmCopy=function(text){
    function fallback(){
      var t=document.createElement('textarea');t.value=text;t.setAttribute('readonly','');t.style.position='fixed';t.style.opacity='0';
      document.body.appendChild(t);t.select();
      var ok=false;try{ok=document.execCommand('copy');}catch(x){}
      t.remove();return ok?Promise.resolve():Promise.reject();
    }
    if(navigator.clipboard&&window.isSecureContext)return navigator.clipboard.writeText(text).catch(fallback);
    return fallback();
  };

  document.querySelectorAll('.password-toggle').forEach(function(btn){
    btn.addEventListener('click',function(){
      var input=document.getElementById(btn.getAttribute('data-target'));
      if(!input)return;
      input.type=input.type==='password'?'text':'password';
      btn.setAttribute('aria-label',input.type==='password'?'Show password':'Hide password');
    });
  });
  document.querySelectorAll('[data-secret-toggle]').forEach(function(btn){
    btn.addEventListener('click',function(){
      var input=document.getElementById(btn.getAttribute('data-secret-toggle'));
      if(!input)return;
      input.type=input.type==='password'?'text':'password';
      btn.textContent=input.type==='password'?'Reveal':'Hide';
    });
  });
  document.querySelectorAll('[data-copy-target]').forEach(function(btn){
    btn.addEventListener('click',function(){
      var input=document.getElementById(btn.getAttribute('data-copy-target'));
      if(!input)return;
      var value=input.value||input.textContent;
      window.mycrmCopy(value).then(function(){toast('Copied.');},function(){toast('Copy failed. Select the text and copy it yourself.','error');});
    });
  });
  var strength=document.getElementById('password-strength');
  var newPass=document.getElementById('new-password');
  if(strength&&newPass){
    newPass.addEventListener('input',function(){
      var v=newPass.value,score=0;
      if(v.length>=10)score+=35;if(/[a-z]/.test(v)&&/[A-Z]/.test(v))score+=25;
      if(/\d/.test(v))score+=20;if(/[^A-Za-z0-9]/.test(v))score+=20;
      strength.style.width=score+'%';
      strength.style.background=score<50?'var(--danger)':score<80?'#d97706':'var(--success)';
      var label=document.getElementById('password-strength-label');
      if(label)label.textContent=score<50?'Weak':score<80?'Good':'Strong';
    });
  }
  document.querySelectorAll('textarea[data-template-preview]').forEach(function(area){
    var meta=document.getElementById(area.getAttribute('data-template-preview'));
    function update(){if(meta)meta.textContent=area.value.length+' characters';}
    area.addEventListener('input',update);update();
  });
  document.querySelectorAll('[data-tabs]').forEach(function(group){
    var buttons=group.querySelectorAll('[data-tab-button]');
    buttons.forEach(function(btn,i){
      btn.setAttribute('role','tab');btn.setAttribute('aria-selected',btn.classList.contains('active')?'true':'false');
      btn.addEventListener('keydown',function(e){
        var step=e.key==='ArrowRight'?1:e.key==='ArrowLeft'?-1:0;if(!step)return;
        e.preventDefault();var next=buttons[(i+step+buttons.length)%buttons.length];next.focus();next.click();
      });
      btn.addEventListener('click',function(){
        buttons.forEach(function(b){b.classList.toggle('active',b===btn);b.setAttribute('aria-selected',b===btn?'true':'false');});
        document.querySelectorAll('[data-tab-panel]').forEach(function(panel){
          panel.hidden=panel.getAttribute('data-tab-panel')!==btn.getAttribute('data-tab-button');
        var target=document.getElementById('settings-'+btn.getAttribute('data-tab-button'));
        if(target)target.scrollIntoView({behavior:'smooth',block:'start'});
        });
      });
    });
  });
  var moreBtn=document.getElementById('more-nav-button');
  var moreSheet=document.getElementById('more-sheet');
  if(moreBtn&&moreSheet){
    moreBtn.addEventListener('click',function(){
      var open=moreSheet.classList.toggle('open');
      moreBtn.setAttribute('aria-expanded',open?'true':'false');
      if(open)moreSheet.scrollTop=0;
    });
    var moreClose=moreSheet.querySelector('.more-close');
    if(moreClose)moreClose.addEventListener('click',function(){moreSheet.classList.remove('open');moreBtn.setAttribute('aria-expanded','false');moreBtn.focus({preventScroll:true});});
    document.addEventListener('click',function(e){
      if(moreSheet.classList.contains('open')&&!moreSheet.contains(e.target)&&e.target!==moreBtn&&!moreBtn.contains(e.target)){
        moreSheet.classList.remove('open');moreBtn.setAttribute('aria-expanded','false');
      }
    });
    document.addEventListener('keydown',function(e){
      if(e.key==='Escape'&&moreSheet.classList.contains('open')){moreSheet.classList.remove('open');moreBtn.setAttribute('aria-expanded','false');moreBtn.focus();}
    });
    // Back/forward restores the page as it was left: never bring back an open sheet (it locks scrolling).
    window.addEventListener('pageshow',function(){moreSheet.classList.remove('open');moreBtn.setAttribute('aria-expanded','false');});
  }
  // Preferred language saves as soon as it is picked; the button is only the no-JavaScript fallback.
  document.querySelectorAll('.lang-form').forEach(function(f){
    var select=f.querySelector('select'),save=f.querySelector('button[type="submit"]');
    if(!select||!save||!f.requestSubmit) return;
    save.hidden=true;
    select.addEventListener('change',function(){f.requestSubmit(save);});
  });
  // Enter on a closed drop-down would send the whole form. Only a button saves.
  document.addEventListener('keydown',function(e){
    var t=e.target;
    if(e.key==='Enter'&&t.tagName==='SELECT'&&t.form&&t.form.method==='post') e.preventDefault();
  });
  // Stage drop-downs follow the Pipeline drop-down: only that pipeline's group is kept in the list.
  // Forms editor has its own Pipeline box; on Add / Edit Lead it is created here (more than one pipeline only).
  document.querySelectorAll('form select[name="stage"]').forEach(function(stage){
    var form=stage.form,action=form.querySelector('input[name="action"]');
    var pipe=form.querySelector('select[name="pipeline_id"]'),lead=!!action&&action.value==='mycrms_save_lead';
    var groups=Array.prototype.slice.call(stage.querySelectorAll('optgroup[data-pipeline]'));
    if(!(pipe||lead)||!groups.length||(lead&&groups.length<2)) return;
    var byId={},fallback=groups[0].getAttribute('data-pipeline');
    groups.forEach(function(g){byId[g.getAttribute('data-pipeline')]=g;if(g.hasAttribute('data-default'))fallback=g.getAttribute('data-pipeline');});
    function owner(){var o=stage.options[stage.selectedIndex],g=o&&o.parentNode;return g&&g.tagName==='OPTGROUP'?g.getAttribute('data-pipeline'):'';}
    var made=!pipe;
    if(made){
      var label=document.createElement('label');label.textContent='Pipeline';
      pipe=document.createElement('select');
      groups.forEach(function(g){pipe.add(new Option(g.label,g.getAttribute('data-pipeline')));});
      pipe.value=owner()||fallback;
      label.appendChild(pipe);
      var at=stage.closest('label');at.parentNode.insertBefore(label,at);
    }
    // A caller sees each stage label only once, so "All" never applies: a made box always names a pipeline.
    function show(reset){
      var want=pipe.value||fallback,keep=owner()===''&&!made?'':stage.value;
      groups.forEach(function(g){if(g.parentNode===stage)stage.removeChild(g);});
      var group=byId[want];
      if(group) stage.insertBefore(group,stage.querySelector('option[value="__add__"]'));
      stage.value=keep;
      if(reset&&(stage.selectedIndex<0||owner()!==want&&(made||keep!==''))){
        stage.value=made&&group&&group.firstElementChild?group.firstElementChild.value:'';
      }
      if(stage.dataset.last!==undefined) stage.dataset.last=stage.value;
    }
    pipe.addEventListener('change',function(){show(true);stage.dispatchEvent(new Event('change',{bubbles:true}));});
    show(false);
  });
  var themeBtn=document.getElementById('theme-toggle');
  if(themeBtn){
    themeBtn.addEventListener('click',function(){
      var next=document.documentElement.getAttribute('data-theme')==='dark'?'light':'dark';
      document.documentElement.setAttribute('data-theme',next);
      var body=new URLSearchParams();body.append('action','mycrms_theme');
      body.append('_wpnonce',themeBtn.getAttribute('data-nonce'));body.append('theme',next);
      fetch(themeBtn.getAttribute('data-ajax'),{method:'POST',credentials:'same-origin',
        headers:{'Content-Type':'application/x-www-form-urlencoded'},body:body.toString()})
        .then(function(r){return r.json();})
        .then(function(res){
          if(!res||!res.success) throw new Error('not saved');
          // Replace the earlier theme message instead of stacking a second one.
          document.querySelectorAll('.client-toast[data-theme-toast]').forEach(function(t){t.remove();});
          toast(next==='dark'?'Dark mode on.':'Light mode on.');
          var region=document.getElementById('client-toasts');
          if(region&&region.lastElementChild)region.lastElementChild.setAttribute('data-theme-toast','');
        })
        .catch(function(){
          document.documentElement.setAttribute('data-theme',next==='dark'?'light':'dark');
          toast('Theme not saved. Refresh the page and try again.','error');
        });
    });
  }
  document.querySelectorAll('table.table').forEach(function(table){
    var heads=Array.from(table.querySelectorAll('thead th')).map(function(th){
      th.setAttribute('scope','col');return th.textContent.trim();
    });
    table.querySelectorAll('tbody tr').forEach(function(row){
      Array.from(row.children).forEach(function(cell,i){
        if(heads[i])cell.setAttribute('data-label',heads[i]);
      });
    });
  });
  var teamSearch=document.getElementById('team-search');
  if(teamSearch){
    var teamWait=0;
    teamSearch.addEventListener('input',function(){
      clearTimeout(teamWait);
      teamWait=setTimeout(function(){
        var q=teamSearch.value.toLowerCase();
        document.querySelectorAll('.user-row').forEach(function(row){
          row.style.display=row.textContent.toLowerCase().indexOf(q)>-1?'':'none';
        });
      },250);
    });
  }

  var all=document.getElementById('select-all');
  function updateCount(){
    var n=document.querySelectorAll('.lead-check:checked').length;
    var el=document.getElementById('bulk-count');
    if(el) el.textContent=n+' selected';
    var bar=document.querySelector('.bulk-bar');
    if(bar) bar.classList.toggle('has-selection', n>0);
    var bulkBtn=document.getElementById('bulk-assign-button'),to=document.querySelector('.bulk-bar select[name="assign_to"]');
    if(bulkBtn)bulkBtn.disabled=n===0||!(to&&to.value);
  }
  if(all){
    var assignTo=document.querySelector('.bulk-bar select[name="assign_to"]');
    if(assignTo)assignTo.addEventListener('change',updateCount);
    all.addEventListener('change',function(){
      document.querySelectorAll('.lead-check').forEach(function(c){c.checked=all.checked;});
      updateCount();
    });
    document.querySelectorAll('.lead-check').forEach(function(c){c.addEventListener('change',updateCount);});
    updateCount();
    var form=document.getElementById('bulk-form');
    if(form) form.addEventListener('submit',function(e){
      if(!document.querySelectorAll('.lead-check:checked').length){
        e.preventDefault(); toast('Select at least one lead first.','error');
      }
    });
  }

  var board=document.querySelector('.kanban');
  if(!board) return;
  var dialog=document.getElementById('stage-dialog');
  var dragged=null;
  var pending=null;

  // Columns show at most 50 cards, so the badge (full total) moves by one instead of being recounted.
  function updateCounts(from,to){
    [[from,-1],[to,1]].forEach(function(p){
      var badge=p[0]&&p[0].querySelector('h3 span');
      if(badge) badge.textContent=Math.max(0,(parseInt(badge.textContent,10)||0)+p[1]);
      var empty=p[0]&&p[0].querySelector('.kanban-empty');
      if(empty) empty.hidden=!!p[0].querySelector('.kanban-card');
    });
  }
  // A moved card must show the new "Move to" choices, "Next:" date and overdue style.
  function refreshCard(card,data){
    card.classList.toggle('overdue',!!data.overdue);
    var next=card.querySelector('.kanban-next');
    if(!next){next=document.createElement('small');card.insertBefore(next,card.querySelector('.kanban-meta'));}
    next.className='kanban-next'+(!data.next?' muted':data.overdue?' danger':'');
    next.textContent=data.next?'Next: '+data.next:'No next step';
    var temp=card.querySelector('.temp');
    if(temp) temp.remove();
    var name=card.querySelector('a');
    if(name&&data.temp) name.insertAdjacentHTML('afterend',' '+data.temp);
    var select=card.querySelector('.stage-move');
    if(!select) return;
    select.length=1;
    data.moves.forEach(function(m){select.add(new Option(m[1],m[0]));});
    select.value='';
  }
  // One move per card at a time: a second one would be sent against the old stage.
  function lockCard(card,on){
    if(!card) return;
    if(on) card.dataset.busy='1'; else delete card.dataset.busy;
    card.setAttribute('aria-busy',on?'true':'false');
    card.draggable=!on;
    card.querySelectorAll('.stage-move,.move-open').forEach(function(el){el.disabled=on;});
  }
  function isBusy(card){
    if(!card||!card.dataset.busy) return false;
    toast('Still saving the last move.','error');
    return true;
  }
  function sendStage(leadId,stage,card,targetCol,extra){
    if(isBusy(card)) return;
    lockCard(card,true);
    var body=new URLSearchParams();
    body.append('action','mycrms_stage_change');
    body.append('_wpnonce',board.getAttribute('data-nonce'));
    body.append('lead_id',leadId);
    body.append('stage',stage);
    Object.keys(extra||{}).forEach(function(k){ if(extra[k]) body.append(k,extra[k]); });
    fetch(board.getAttribute('data-ajax'),{method:'POST',credentials:'same-origin',
      headers:{'Content-Type':'application/x-www-form-urlencoded'},body:body.toString()})
      .then(function(r){return r.json();})
      .then(function(res){
        if(res.success){
          var previousCol=card?card.closest('.kanban-col'):null;
          if(card&&targetCol) targetCol.querySelector('.kanban-drop').appendChild(card);
          if(previousCol&&targetCol&&previousCol!==targetCol) updateCounts(previousCol,targetCol);
          if(card&&res.data&&res.data.card) refreshCard(card,res.data.card);
          if(res.data&&res.data.previous_stage&&card&&previousCol){
            var region=document.getElementById('client-toasts');
            if(region){
              var undo=document.createElement('div');undo.className='client-toast';
              undo.innerHTML='Stage updated. <button type="button" class="btn btn-small btn-ghost">Undo</button>';
              undo.querySelector('button').addEventListener('click',function(){
                undo.remove();sendStage(leadId,res.data.previous_stage,card,previousCol,{undo:1});
              });
              region.appendChild(undo);setTimeout(function(){undo.remove();},8000);
            }
          }
        }else{
          toast((res.data&&res.data.message)||'Stage change failed.','error');
        }
      })
      .catch(function(){toast('Network error. Refresh the page and try again.','error');})
      .then(function(){lockCard(card,false);});
  }
  // ask: the move came from a drop-down, so nothing changes until "Update Stage" is pressed. A drag is its own confirmation.
  function requestStage(leadId,stage,card,targetCol,ask){
    if(isBusy(card)) return;
    var col=targetCol||board.querySelector('.kanban-col[data-stage="'+stage+'"]');
    var needs=((col&&col.getAttribute('data-needs'))||'').split(' ').filter(Boolean);
    if(!needs.length&&(!ask||!dialog||typeof dialog.showModal!=='function')){
      if(ask) { toast('Open the lead to change its stage.','error'); return; }
      sendStage(leadId,stage,card,targetCol,{});
      return;
    }
    if(!dialog||typeof dialog.showModal!=='function'){
      toast('Open the lead to complete this stage change.','error');
      return;
    }
    pending={leadId:leadId,stage:stage,card:card,targetCol:targetCol,needs:needs};
    var need=function(n){return needs.indexOf(n)!==-1;};
    var dated=need('followup')||need('visit');
    document.getElementById('stage-dialog-title').textContent=
      need('reason')?'Reject Lead':need('deal')?'Mark Booked':dated?'Schedule Date':
      'Move to '+((col&&col.querySelector('h3').firstChild.textContent.trim())||'this stage')+'?';
    document.getElementById('stage-reason-wrap').style.display=need('reason')?'flex':'none';
    document.getElementById('stage-date-wrap').style.display=
      dated?'flex':'none';
    // Required only while shown, so the browser keeps the dialog open until a date is picked.
    document.getElementById('stage-date').required=dated;
    document.getElementById('stage-deal-wrap').style.display=need('deal')?'flex':'none';
    dialog.returnValue='';
    ['stage-date','stage-deal'].forEach(function(id){var el=document.getElementById(id);if(el)el.value='';});
    var rs=document.getElementById('stage-reason');if(rs)rs.selectedIndex=0;
    dialog.showModal();
  }
  if(dialog){
    dialog.addEventListener('close',function(){
      if(dialog.returnValue!=='confirm'||!pending) { pending=null; return; }
      var extra={};
      var need=function(n){return pending.needs.indexOf(n)!==-1;};
      if(need('reason')) extra.rejection_reason=document.getElementById('stage-reason').value;
      if(need('followup')) extra.next_followup_at=document.getElementById('stage-date').value.replace('T',' ');
      if(need('visit')) extra.site_visit_at=document.getElementById('stage-date').value.replace('T',' ');
      if(need('deal')) extra.deal_value=document.getElementById('stage-deal').value;
      if((need('followup')||need('visit'))&&!document.getElementById('stage-date').value){
        toast('Select a date and time.','error'); pending=null; return;
      }
      sendStage(pending.leadId,pending.stage,pending.card,pending.targetCol,extra);
      pending=null;
    });
  }

  board.querySelectorAll('.kanban-card').forEach(function(card){
    card.addEventListener('dragstart',function(){dragged=card;card.classList.add('dragging');});
    card.addEventListener('dragend',function(){card.classList.remove('dragging');dragged=null;});
  });
  board.querySelectorAll('.stage-move').forEach(function(select){
    select.addEventListener('change',function(){
      if(!select.value) return;
      var card=select.closest('.kanban-card');
      var col=board.querySelector('.kanban-col[data-stage="'+select.value+'"]');
      requestStage(select.getAttribute('data-lead'),select.value,card,col,true);
      select.value='';
    });
  });
  board.querySelectorAll('.kanban-col').forEach(function(col){
    col.addEventListener('dragover',function(e){e.preventDefault();col.classList.add('drag-over');});
    col.addEventListener('dragleave',function(){col.classList.remove('drag-over');});
    col.addEventListener('drop',function(e){
      e.preventDefault();col.classList.remove('drag-over');
      if(!dragged) return;
      if(dragged.closest('.kanban-col')===col){dragged=null;return;}
      requestStage(dragged.getAttribute('data-lead'),col.getAttribute('data-stage'),dragged,col);
    });
  });
})();



/* Media preview, drag-drop, lightbox */
(function(){
  document.querySelectorAll('[data-image-preview]').forEach(function(input){
    var zone=input.closest('.drop-zone');
    function preview(){
      var holder=input.parentElement.querySelector('.upload-preview');
      if(!holder)return;holder.innerHTML='';
      Array.prototype.slice.call(input.files||[],0,20).forEach(function(file){
        var item=document.createElement('span');item.className='preview-item';
        if(file.type.indexOf('image/')===0){
          var img=document.createElement('img');img.alt=file.name;img.src=URL.createObjectURL(file);
          img.onload=function(){URL.revokeObjectURL(img.src);};item.appendChild(img);
        }
        var label=document.createElement('small');label.textContent=file.name+' ('+Math.round(file.size/1024)+' KB)';
        item.appendChild(label);holder.appendChild(item);
      });
    }
    input.addEventListener('change',preview);
    if(zone){
      ['dragenter','dragover'].forEach(function(event){zone.addEventListener(event,function(e){e.preventDefault();zone.classList.add('dragging');});});
      ['dragleave','drop'].forEach(function(event){zone.addEventListener(event,function(e){e.preventDefault();zone.classList.remove('dragging');});});
      zone.addEventListener('drop',function(e){
        if(e.dataTransfer&&e.dataTransfer.files.length){input.files=e.dataTransfer.files;preview();}
      });
    }
  });
  document.querySelectorAll('[data-lightbox]').forEach(function(button){
    button.addEventListener('click',function(){
      var dialog=document.createElement('dialog');dialog.className='lightbox';
      dialog.innerHTML='<button type="button" class="btn btn-ghost" aria-label="Close image">Close</button><img alt="Property image">';
      dialog.querySelector('img').src=button.getAttribute('data-lightbox');
      dialog.querySelector('button').addEventListener('click',function(){dialog.close();dialog.remove();});
      dialog.addEventListener('click',function(e){if(e.target===dialog){dialog.close();dialog.remove();}});
      document.body.appendChild(dialog);
      if(dialog.showModal)dialog.showModal();else dialog.setAttribute('open','');
    });
  });
})();

/* CSV preview */
(function(){
  document.querySelectorAll('[data-csv-preview]').forEach(function(input){
    input.addEventListener('change',function(){
      var file=input.files&&input.files[0];var holder=input.parentElement.querySelector('.csv-preview');
      if(!file||!holder)return;
      file.slice(0,65536).text().then(function(text){
        var rows=text.trim().split(/\r?\n/).slice(0,6).map(function(line){return line.split(',');});
        var table=document.createElement('table');table.className='table';
        rows.forEach(function(cells,index){
          var tr=document.createElement('tr');
          cells.forEach(function(cell){
            var td=document.createElement(index===0?'th':'td');td.textContent=cell;tr.appendChild(td);
          });table.appendChild(tr);
        });
        holder.innerHTML='<h3>Preview — first rows</h3>';holder.appendChild(table);
      });
    });
  });
})();

/* Sidebar collapse + profile dropdown */
(function(){
  try{
    if(localStorage.getItem('mycrm_sidebar_collapsed')==='1')document.body.classList.add('sidebar-collapsed');
  }catch(e){}
  var toggle=document.querySelector('.sidebar-toggle');
  if(toggle){
    var sync=function(){
      var collapsed=document.body.classList.contains('sidebar-collapsed');
      toggle.setAttribute('aria-expanded',collapsed?'false':'true');
      toggle.setAttribute('aria-label',collapsed?'Expand sidebar':'Collapse sidebar');
    };sync();
    toggle.addEventListener('click',function(){
      document.body.classList.toggle('sidebar-collapsed');sync();
      try{localStorage.setItem('mycrm_sidebar_collapsed',document.body.classList.contains('sidebar-collapsed')?'1':'0');}catch(e){}
    });
  }
  document.querySelectorAll('.profile-menu').forEach(function(menu){
    var button=menu.querySelector('.top-user');var dropdown=menu.querySelector('.profile-dropdown');
    if(!button||!dropdown)return;
    button.addEventListener('click',function(){
      var open=dropdown.hidden;dropdown.hidden=!open;button.setAttribute('aria-expanded',open?'true':'false');
    });
    document.addEventListener('click',function(e){
      if(!menu.contains(e.target)){dropdown.hidden=true;button.setAttribute('aria-expanded','false');}
    });
    menu.addEventListener('keydown',function(e){
      if(e.key==='Escape'&&!dropdown.hidden){dropdown.hidden=true;button.setAttribute('aria-expanded','false');button.focus();}
    });
  });
})();

/* Settings tab filtering + clean dirty state */
(function(){
  var note=document.getElementById('unsaved-note');if(note)note.hidden=true;
  document.querySelectorAll('form').forEach(function(form){delete form.dataset.dirty;});
  var buttons=document.querySelectorAll('[data-tab-button]');
  var panels=document.querySelectorAll('[data-setting-tab]');
  if(!buttons.length||!panels.length)return;
  function show(name){
    panels.forEach(function(panel){panel.hidden=panel.getAttribute('data-setting-tab')!==name;});
  }
  show('general');
  buttons.forEach(function(btn){btn.addEventListener('click',function(){show(btn.getAttribute('data-tab-button'));});});
  /* An invalid field on a hidden tab would block Save with no message: open its tab. */
  var opened=false;
  document.addEventListener('invalid',function(e){
    var panel=e.target.closest&&e.target.closest('[data-setting-tab]');
    if(!panel||opened)return;
    opened=true;setTimeout(function(){opened=false;},0);
    var name=panel.getAttribute('data-setting-tab');show(name);
    buttons.forEach(function(b){b.classList.toggle('active',b.getAttribute('data-tab-button')===name);});
  },true);
})();

document.addEventListener('submit',function(e){
 var f=e.target;if(!f.querySelector('[data-ajax-update]'))return;e.preventDefault();
 var btn=f.querySelector('button');btn.disabled=true;btn.textContent='Checking...';
 var status=document.getElementById('update-check-status');
 if(status)status.textContent='Checking for updates...';
 var c=new AbortController();var timer=setTimeout(function(){c.abort();},12000);
 fetch((f.getAttribute('action')||'').replace('admin-post.php','admin-ajax.php'),{method:'POST',body:new FormData(f),signal:c.signal,credentials:'same-origin'})
 .then(function(r){return r.text();}).then(function(t){
   clearTimeout(timer);
   var j=null;try{j=JSON.parse(t);}catch(err){}
   btn.disabled=false;btn.textContent='Check for Updates';
   var msg;
   if(!j){msg='Update check failed: server returned an unexpected response. Current version is unchanged.';}
   else if(j.success){msg=(j.data&&j.data.message)||(j.data&&j.data.available?'Update available: v'+j.data.latest:'No newer release found.');}
   else{msg=(j.data&&j.data.message)||'Update check failed safely. Try again.';}
   if(status)status.textContent=msg;
   if(window.mycrmToast)window.mycrmToast(msg,j&&j.success?'success':'error');else alert(msg);
 }).catch(function(err){
   clearTimeout(timer);
   btn.disabled=false;btn.textContent='Check for Updates';
   var msg=(err&&err.name==='AbortError')
     ?'Update check timed out after 12 seconds. Check internet/GitHub access and try again.'
     :'Update check failed (network error). Current version is unchanged.';
   if(status)status.textContent=msg;
   if(window.mycrmToast)window.mycrmToast(msg,'error');else alert(msg);
 });
});

/* Visual workflow canvas: linked nodes, connector lines, inspector */
(function(){
var cv=document.getElementById('flow-canvas'),ta=document.getElementById('graph-json');
if(!cv||!ta)return;
var REG={},STG={};try{REG=JSON.parse(cv.getAttribute('data-registry')||'{}');STG=JSON.parse(cv.getAttribute('data-stages')||'{}');}catch(e){}
var GRP=[];try{GRP=JSON.parse(cv.getAttribute('data-stage-groups')||'[]');}catch(e){}
// Every stage field in the editor: grouped by pipeline when there is more than one.
function addStages(select,value){
 var add=function(box,k,label){var o=el('option','',label);o.value=k;if(String(value)===k)o.selected=true;box.appendChild(o);};
 if(GRP.length<2){for(var s in STG)add(select,s,STG[s]);return;}
 GRP.forEach(function(p){var og=el('optgroup');og.label=p.label;for(var k in p.stages)add(og,k,p.stages[k]);select.appendChild(og);});
}
var W=220,H=98,NS='http://www.w3.org/2000/svg',g,sel=null,bad=false,FLD={},SRC={};
try{FLD=JSON.parse(cv.getAttribute('data-fields')||'{}');SRC=JSON.parse(cv.getAttribute('data-sources')||'{}');}catch(e){}
var ICON={triggers:'⚡',conditions:'⑂',waits:'⏱',actions:'▶',end:'■'};
var EDGES=['next','yes','no','timeout_next'];
function kindOf(t){for(var k in REG){if(REG[k].indexOf(t)>-1)return k;}return 'actions';}
function pretty(t){var s=String(t||'').replace('followup','follow-up').replace('whatsapp','WhatsApp').replace(/_/g,' ');return s.charAt(0).toUpperCase()+s.slice(1);}
function parse(strict){try{var x=JSON.parse(ta.value);if(!x||typeof x!=='object')throw 0;if(!Array.isArray(x.nodes))x.nodes=[];if(!x.trigger)x.trigger={type:'lead_created'};x.version=1;x.nodes.forEach(function(n){if(n&&Array.isArray(n.cases))n.cases=Object.assign({},n.cases);if(n&&Array.isArray(n.config))n.config=Object.assign({},n.config);});return x;}catch(e){if(strict)return null;bad=true;return {version:1,trigger:{type:'lead_created'},nodes:[]};}}
function save(){ta.value=JSON.stringify(g,null,2);bad=false;ta.classList.remove('invalid');}
/* Changing a step's type must not leave connections or settings the new type cannot use. */
function retype(n,type){
 var old=n.type,follow=old==='if_else'?(n.yes||n.no||''):(n.next||''),fin=type==='end'||type==='goal';
 (SCHEMA[old]||[]).forEach(function(d){if(!(SCHEMA[type]||[]).some(function(x){return x[0]===d[0];}))delete n.config[d[0]];});
 delete n.yes;delete n.no;delete n.cases;delete n.timeout_next;n.next='';n.type=type;
 if(type==='if_else'){n.yes=follow;n.no='';}else if(!fin)n.next=follow;
 if(type==='switch')n.cases={};
}
function byId(id){for(var i=0;i<g.nodes.length;i++)if(g.nodes[i].id===id)return g.nodes[i];return null;}
function outs(n){var o=[];EDGES.forEach(function(k){if(n[k])o.push([k,n[k]]);});
 if(n.cases&&typeof n.cases==='object')Object.keys(n.cases).forEach(function(c){if(n.cases[c])o.push(['case:'+c,n.cases[c]]);});return o;}
function layout(force){
 var lvl={},q=[],first=g.nodes[0];if(!first)return;lvl[first.id]=0;q.push(first.id);
 while(q.length){var id=q.shift(),n=byId(id);if(!n)continue;outs(n).forEach(function(e){if(lvl[e[1]]===undefined&&byId(e[1])){lvl[e[1]]=lvl[id]+1;q.push(e[1]);}});}
 var max=0;for(var k in lvl)max=Math.max(max,lvl[k]);
 g.nodes.forEach(function(n){if(lvl[n.id]===undefined)lvl[n.id]=++max;});
 var rows={};g.nodes.forEach(function(n){(rows[lvl[n.id]]=rows[lvl[n.id]]||[]).push(n);});
 var widest=0;for(var r in rows)widest=Math.max(widest,rows[r].length);
 var total=Math.max(widest*(W+50),640);
 for(var r2 in rows){rows[r2].forEach(function(n,i){if(force||typeof n.x!=='number'||typeof n.y!=='number'){
   n.x=Math.round(total/2-(rows[r2].length*(W+50)-50)/2+i*(W+50));n.y=130+r2*(H+60);}});}
}
function svgEl(t,a){var e=document.createElementNS(NS,t);for(var k in a)e.setAttribute(k,a[k]);return e;}
function el(t,c,txt){var e=document.createElement(t);if(c)e.className=c;if(txt!==undefined)e.textContent=txt;return e;}
var stage,svg,panel,sizer,wrap,Z=1,pop=null,lastMax=[700,420];
var TI={update_field:'✏️',wait_delay:'⏱',wait_until:'📅',wait_event:'⏳',if_else:'⑂',switch:'🔀',assign:'👤',change_stage:'🔁',add_tag:'🏷',remove_tag:'🏷',create_followup:'✅',send_email:'✉️',send_whatsapp_template:'💬',notify:'🔔',add_note:'📝',enroll_workflow:'➕',remove_workflow:'➖',webhook:'🌐',end:'■',goal:'🏁'};
function icoOf(t){return TI[t]||ICON[kindOf(t)]||'▶';}
function rm(e){e.remove();}
function outlets(n){var o=[];
 if(n.type==='end'||n.type==='goal')return o;
 if(n.type==='if_else'){o.push({k:'yes',lab:'Yes',col:'#12a150'});o.push({k:'no',lab:'No',col:'#d92d20'});}
 else if(n.type==='switch'){Object.keys(n.cases||{}).forEach(function(c){o.push({k:'case:'+c,lab:c,col:'#6d5df6'});});o.push({k:'next',lab:'Otherwise',col:'#98a2b3'});}
 else{o.push({k:'next',lab:'',col:'#6d5df6'});if(n.type==='wait_event')o.push({k:'timeout_next',lab:'Timeout',col:'#f79009'});}
 return o;}
function getOut(n,k){return k.indexOf('case:')===0?(n.cases||{})[k.slice(5)]:n[k];}
function setOut(n,k,v){if(k.indexOf('case:')===0){n.cases=n.cases||{};n.cases[k.slice(5)]=v;}else n[k]=v;}
function mk(type){var n={id:type+'_'+Math.random().toString(36).slice(2,6),type:type,config:type==='wait_delay'?{hours:1}:{},next:''};if(type==='if_else'){n.yes='';n.no='';}if(type==='switch')n.cases={};return n;}
function done(n){sel=n.id;layout(false);save();render();}
function insertOnEdge(src,k,type){var t=getOut(src,k),n=mk(type);
 if(type==='if_else')n.yes=t||'';else if(type!=='end'&&type!=='goal')n.next=t||'';
 setOut(src,k,n.id);g.nodes.push(n);done(n);}
function appendAt(src,k,type){var n=mk(type);setOut(src,k,n.id);g.nodes.push(n);done(n);}
function insertBeforeStart(type){var n=mk(type);if(g.nodes[0]&&type!=='end'&&type!=='goal'){if(type==='if_else')n.yes=g.nodes[0].id;else n.next=g.nodes[0].id;}g.nodes.unshift(n);done(n);}
function firstStep(type){var n=mk(type);g.nodes.push(n);done(n);}
function removeNode(n){var bridge=(n.type!=='if_else'&&n.type!=='switch'&&n.type!=='end'&&n.type!=='goal')?(n.next||''):'';
 var wasFirst=g.nodes[0]===n;g.nodes=g.nodes.filter(function(x){return x!==n;});
 g.nodes.forEach(function(x){EDGES.forEach(function(k){if(x[k]===n.id)x[k]=bridge;});if(x.cases)Object.keys(x.cases).forEach(function(c){if(x.cases[c]===n.id)x.cases[c]=bridge;});});
 if(wasFirst&&bridge){var b=byId(bridge);if(b){g.nodes=g.nodes.filter(function(x){return x!==b;});g.nodes.unshift(b);}}
 sel=null;save();render();}
function dupNode(n){var c=JSON.parse(JSON.stringify(n));c.id=n.type+'_'+Math.random().toString(36).slice(2,6);c.next='';if(c.type==='if_else'){c.yes='';c.no='';}if(c.cases)Object.keys(c.cases).forEach(function(k){c.cases[k]='';});if(c.timeout_next)c.timeout_next='';c.x=n.x+30;c.y=n.y+30;g.nodes.push(c);sel=c.id;save();render();}
function closePicker(){if(pop){pop.remove();pop=null;}document.removeEventListener('pointerdown',outside,true);document.removeEventListener('keydown',escKey,true);}
function outside(e){if(pop&&!pop.contains(e.target))closePicker();}
function escKey(e){if(e.key==='Escape')closePicker();}
function openPicker(anchor,onPick){
 closePicker();pop=el('div','flow-pop');
 var q=el('input');q.type='search';q.placeholder='Search steps…';q.setAttribute('aria-label','Search steps');pop.appendChild(q);
 var list=el('div','flow-pop-list');pop.appendChild(list);
 var names={conditions:'Conditions',waits:'Wait',actions:'Actions',end:'Finish'};
 function draw(){list.innerHTML='';var term=q.value.trim().toLowerCase();
  Object.keys(REG).forEach(function(k){if(k==='triggers')return;
   var items=REG[k].filter(function(t){return !term||(pretty(t)+' '+(DESC[t]||'')).toLowerCase().indexOf(term)>-1;});if(!items.length)return;
   list.appendChild(el('div','flow-pop-h',names[k]||k));
   items.forEach(function(t){var b=el('button','flow-pop-item');b.type='button';
    b.innerHTML='<span class="fn-ico k-'+k+'"></span><span><strong></strong><small></small></span>';
    b.querySelector('.fn-ico').textContent=icoOf(t);b.querySelector('strong').textContent=pretty(t);b.querySelector('small').textContent=DESC[t]||'';
    b.addEventListener('click',function(){closePicker();onPick(t);});list.appendChild(b);});});
  if(!list.children.length)list.appendChild(el('p','muted','No matching step'));}
 q.addEventListener('input',draw);draw();wrap.appendChild(pop);
 var wr=wrap.getBoundingClientRect(),ar=anchor.getBoundingClientRect();
 var left=Math.max(8,Math.min(ar.left-wr.left+ar.width/2-150,wr.width-308)),top=ar.top-wr.top+ar.height+8;
 if(top+330>wr.height)top=Math.max(8,ar.top-wr.top-338);
 pop.style.left=left+'px';pop.style.top=top+'px';
 /* On phones the picker is a bottom sheet; opening the keyboard would cover it. */
 if(!window.matchMedia('(max-width:768px)').matches)setTimeout(function(){q.focus();},0);
 setTimeout(function(){document.addEventListener('pointerdown',outside,true);document.addEventListener('keydown',escKey,true);},0);
}
function build(){
 var sl=cv.scrollLeft,st=cv.scrollTop;
 cv.innerHTML='';sizer=el('div','flow-sizer');stage=el('div','flow-stage');svg=svgEl('svg',{class:'flow-lines'});
 var defs=svgEl('defs',{});var m=svgEl('marker',{id:'flow-arrow',viewBox:'0 0 10 10',refX:'9',refY:'5',markerWidth:'7',markerHeight:'7',orient:'auto-start-reverse'});
 m.appendChild(svgEl('path',{d:'M0 0L10 5L0 10z',fill:'#6d5df6'}));defs.appendChild(m);svg.appendChild(defs);
 stage.appendChild(svg);sizer.appendChild(stage);cv.appendChild(sizer);cv.scrollLeft=sl;cv.scrollTop=st;
}
function reach(){var seen={},q=g.nodes[0]?[g.nodes[0].id]:[];while(q.length){var id=q.shift();if(seen[id])continue;seen[id]=1;var n=byId(id);if(n)outs(n).forEach(function(e){q.push(e[1]);});}return seen;}
function render(){
 closePicker();layout(false);build();var seen=reach(),maxX=700,maxY=420;
 var first=g.nodes[0],tx=first?first.x:260,tn=el('div','flow-node flow-trigger k-triggers'+(sel==='__t'?' is-sel':''));
 tn.style.left=tx+'px';tn.style.top='24px';tn.innerHTML='<span class="fn-ico">⚡</span><div><strong></strong><small>Trigger</small></div>';
 tn.querySelector('strong').textContent=pretty(g.trigger.type);
 tn.addEventListener('click',function(){sel='__t';render();});keyable(tn,'__t');stage.appendChild(tn);
 g.nodes.forEach(function(n,i){
  var k=kindOf(n.type),d=el('div','flow-node k-'+k+(sel===n.id?' is-sel':'')+(seen[n.id]?'':' is-orphan'));
  d.style.left=n.x+'px';d.style.top=n.y+'px';d.dataset.id=n.id;
  d.innerHTML='<span class="fn-ico"></span><div><strong></strong><small></small></div><span class="fn-tools"><button type="button" data-a="dup" title="Duplicate step" aria-label="Duplicate step">⧉</button><button type="button" data-a="del" title="Delete step" aria-label="Delete step">✕</button></span>';
  d.querySelector('.fn-ico').textContent=icoOf(n.type);d.querySelector('strong').textContent=pretty(n.type);
  d.querySelector('small').textContent=(i===0?'Start · ':'')+nodeHint(n);
  maxX=Math.max(maxX,n.x+W+80);maxY=Math.max(maxY,n.y+H+110);
  Array.prototype.forEach.call(d.querySelectorAll('.fn-tools button'),function(b){
   b.addEventListener('pointerdown',function(e){e.stopPropagation();});
   b.addEventListener('click',function(e){e.stopPropagation();if(b.getAttribute('data-a')==='del')removeNode(n);else dupNode(n);});});
  /* Phones: a finger pans the canvas, so a step is opened by tapping it, not dragged. */
  d.addEventListener('click',function(){if(window.matchMedia('(max-width:768px)').matches){sel=n.id;render();}});
  d.addEventListener('pointerdown',function(e){
   if(window.matchMedia('(max-width:768px)').matches)return;
   if(e.button)return;var sx=e.clientX-n.x*Z,sy=e.clientY-n.y*Z,moved=false;d.setPointerCapture(e.pointerId);
   function mv(ev){var nx=Math.max(0,Math.round((ev.clientX-sx)/Z)),ny=Math.max(60,Math.round((ev.clientY-sy)/Z));
    if(Math.abs(nx-n.x)+Math.abs(ny-n.y)>3)moved=true;n.x=nx;n.y=ny;d.style.left=nx+'px';d.style.top=ny+'px';lines();}
   function up(){d.removeEventListener('pointermove',mv);d.removeEventListener('pointerup',up);save();if(!moved){sel=n.id;}render();}
   d.addEventListener('pointermove',mv);d.addEventListener('pointerup',up);});
  keyable(d,n.id);
  stage.appendChild(d);
 });
 lastMax=[maxX,maxY];
 stage.style.width=maxX+'px';stage.style.height=maxY+'px';svg.setAttribute('width',maxX);svg.setAttribute('height',maxY);
 stage.style.transform='scale('+Z+')';sizer.style.width=Math.round(maxX*Z)+'px';sizer.style.height=Math.round(maxY*Z)+'px';
 lines();inspector();status();zoomLabel();
}
/* Keyboard: Enter or Space opens a step's settings, like a click. Focus returns to the redrawn card. */
function keyable(node,id){
 node.tabIndex=0;node.setAttribute('role','button');
 node.addEventListener('keydown',function(e){
  if(e.target!==node||(e.key!=='Enter'&&e.key!==' '))return;
  e.preventDefault();
  node.click(); // the phone settings sheet opens from this click
  if(sel!==id){sel=id;render();}
  var again=stage.querySelector(id==='__t'?'.flow-trigger':'[data-id="'+id+'"]');if(again)again.focus();
 });
}
function nodeHint(n){var c=n.config||{};
 if(window.mycrmFlow)return window.mycrmFlow.summary(n,STG);
 if(n.type==='change_stage'&&c.stage)return '→ '+(STG[c.stage]||c.stage);
 if(n.type==='wait_delay')return [c.days&&c.days+'d',c.hours&&c.hours+'h',c.minutes&&c.minutes+'m'].filter(Boolean).join(' ')||'set delay';
 if(n.type==='if_else'&&c.field)return c.field+' '+(c.operator||'');
 if(n.type==='add_tag'&&c.tag)return '#'+c.tag;
 if(n.type==='send_email'&&c.subject)return c.subject;
 return n.id;}
function lines(){
 Array.prototype.slice.call(svg.querySelectorAll('.flow-edge,.flow-label,.flow-stub')).forEach(rm);
 Array.prototype.slice.call(stage.querySelectorAll('.flow-plus')).forEach(rm);
 function edge(x1,y1,x2,y2,label,color,at){
  var dy=Math.max(40,Math.abs(y2-y1)/2),p=svgEl('path',{class:'flow-edge',d:'M'+x1+' '+y1+' C '+x1+' '+(y1+dy)+', '+x2+' '+(y2-dy)+', '+x2+' '+y2,fill:'none',stroke:color||'#6d5df6','stroke-width':2,'marker-end':'url(#flow-arrow)'});
  svg.appendChild(p);
  if(label){var t=svgEl('text',{class:'flow-label',x:at[0],y:at[1]-22,'text-anchor':'middle'});t.textContent=label;svg.appendChild(t);} // sits above that edge's + button
 }
 function stub(x,y,label,color){svg.appendChild(svgEl('path',{class:'flow-stub',d:'M'+x+' '+y+' L'+x+' '+(y+30),fill:'none',stroke:color,'stroke-width':2,'stroke-dasharray':'4 4'}));
  if(label){var t=svgEl('text',{class:'flow-label',x:x,y:y+16,'text-anchor':'middle'});t.textContent=label;svg.appendChild(t);}}
 function plus(x,y,title,fn){var b=el('button','flow-plus','+');b.type='button';b.title=title;b.setAttribute('aria-label',title);b.style.left=x+'px';b.style.top=y+'px';
  b.addEventListener('pointerdown',function(e){e.stopPropagation();});b.addEventListener('click',function(e){e.stopPropagation();openPicker(b,fn);});stage.appendChild(b);}
 var first=g.nodes[0],tx=(first?first.x:260)+W/2,ty=24+H-14;
 if(first){edge(tx,ty,first.x+W/2,first.y,'');plus(tx,(ty+first.y)/2,'Insert a step before the start',insertBeforeStart);}
 else{stub(tx,ty,'','#6d5df6');plus(tx,ty+44,'Add the first step',firstStep);}
 g.nodes.forEach(function(n){var os=outlets(n);
  os.forEach(function(o,i){
   var sx=n.x+W/2+(os.length>1?(i-(os.length-1)/2)*60:0),sy=n.y+H-14,tid=getOut(n,o.k),t=tid&&byId(tid);
   if(t){var bp=bez(sx,sy,t.x+W/2,t.y,os.length>1?0.36+0.12*(i%3):0.5);edge(sx,sy,t.x+W/2,t.y,o.lab,o.col,bp);plus(bp[0],bp[1],'Insert a step here',function(type){insertOnEdge(n,o.k,type);});}
   else{stub(sx,sy,o.lab,o.col);plus(sx,sy+44,'Add a step'+(o.lab?' ('+o.lab+')':''),function(type){appendAt(n,o.k,type);});}
  });});
}
function bez(x1,y1,x2,y2,t){var dy=Math.max(40,Math.abs(y2-y1)/2),u=1-t,
 y1c=y1+dy,y2c=y2-dy;return [u*u*u*x1+3*u*u*t*x1+3*u*t*t*x2+t*t*t*x2,u*u*u*y1+3*u*u*t*y1c+3*u*t*t*y2c+t*t*t*y2];}
function zoomLabel(){var z=wrap&&wrap.querySelector('[data-z=label]');if(z)z.textContent=Math.round(Z*100)+'%';}
function setZ(z){Z=Math.max(.4,Math.min(1.6,Math.round(z*100)/100));render();}
function initWrap(){
 wrap=el('div','flow-wrap');cv.parentNode.insertBefore(wrap,cv);wrap.appendChild(cv);
 var zb=el('div','flow-zoom');
 [['−','Zoom out',function(){setZ(Z-.1);}],['100%','Reset zoom',function(){setZ(1);}],['+','Zoom in',function(){setZ(Z+.1);}],['Fit','Fit to screen',function(){setZ(Math.min(1,(cv.clientWidth-24)/lastMax[0]));}]].forEach(function(d,i){
  var b=el('button','',d[0]);b.type='button';b.title=d[1];b.setAttribute('aria-label',d[1]);if(i===1)b.setAttribute('data-z','label');b.addEventListener('click',d[2]);zb.appendChild(b);});
 wrap.appendChild(zb);
 cv.addEventListener('wheel',function(e){if(e.ctrlKey||e.metaKey){e.preventDefault();setZ(Z+(e.deltaY<0?.1:-.1));}},{passive:false});
}
function field(label,node){var l=el('label','',label);l.appendChild(node);return l;}
function nodeSelect(cur,onc,allowBlank){var s=el('select');var o=el('option','','— none (end) —');o.value='';s.appendChild(o);
 g.nodes.forEach(function(n){var op=el('option','',pretty(n.type)+' · '+n.id);op.value=n.id;if(n.id===cur)op.selected=true;s.appendChild(op);});
 s.addEventListener('change',function(){onc(s.value);save();render();});return s;}

var REASONS={price_high:'Price high',no_budget:'No budget',not_interested:'Not interested',no_requirement:'No requirement',timing:'Timing',competitor:'Competitor',already_purchased:'Already purchased',no_response:'No response',location:'Location',not_fit:'Not fit',loan_issue:'Loan issue',other:'Other'};
var FIELDS={stage:'Stage',source:'Source',city:'City',budget:'Budget',rejection_reason:'Rejection reason',disposition:'Last call disposition',days_in_stage:'Days in stage',call_count:'Call count',opt_in:'WhatsApp opt-in (1/0)',tag:'Tag'};
var OPS={equals:'equals',not_equals:'does not equal','in':'is one of',not_in:'is not one of',gt:'greater than',gte:'at least',lt:'less than',lte:'at most',contains:'contains'};
var TOK=(window.MYCRM_PV&&window.MYCRM_PV.tokens)||['{name}'];
var YESNO={'1':'Yes'};
var DESC={update_field:'Change a field on the lead',wait_delay:'Pause for minutes / hours / days',wait_until:'Pause until a lead date',wait_event:'Pause until an event happens',if_else:'Branch Yes / No on a lead field',switch:'Branch by the value of a field',assign:'Round-robin or least-loaded owner',change_stage:'Move lead to a stage',add_tag:'Add a tag',remove_tag:'Remove a tag',create_followup:'Create a follow-up task',send_email:'Email the lead (quiet hours + opt-out)',send_whatsapp_template:'WhatsApp template or click-to-chat task',notify:'Internal notification',add_note:'Write a timeline note',enroll_workflow:'Start another workflow',remove_workflow:'Exit another workflow',webhook:'POST to an allow-listed URL',goal:'Goal reached',end:'End of the workflow'};
var CATS={utility:'Utility (service message)',marketing:'Marketing (7-day cap)'};
var SCHEMA={
 wait_delay:[['minutes','Minutes','number'],['hours','Hours','number'],['days','Days','number'],['business_hours','Quiet hours: resume 9am-8pm only','select',YESNO]],
 update_field:[['field','Lead field','select',null],['value','New value','text']],
 wait_until:[['field','Lead date','select',{site_visit_at:'Site visit date',next_followup_at:'Next follow-up date'}],['offset_hours','Offset hours (negative = before)','number'],['business_hours','Quiet hours: resume 9am-8pm only','select',YESNO]],
 wait_event:[['event','Wait for event','select',{lead_assigned:'Lead assigned',stage_changed:'Stage changed',call_logged:'Call logged',site_visit_done:'Site visit done',site_visit_scheduled:'Site visit scheduled'}],['timeout_hours','Timeout (hours)','number']],
 if_else:[['field','Check field','select',FIELDS],['operator','Operator','select',OPS],['value','Value (comma-separated for “is one of”)','auto']],
 'switch':[['field','Switch on field','select',FIELDS]],
 assign:[['mode','Assignment mode','select',{round_robin:'Round-robin',least_loaded:'Least loaded'}],['team_id','Team ID (optional pool)','number'],['user_id','Fixed user ID (optional)','number']],
 change_stage:[['stage','Move to stage','stage'],['rejection_reason','Rejection reason (if Rejected)','select',REASONS],['followup_days','Follow-up in days (if Follow-Up)','number']],
 add_tag:[['tag','Tag','text']],remove_tag:[['tag','Tag','text']],
 create_followup:[['title','Task title','text','tok'],['days','Due in days','number'],['allow_closed','Also for booked / rejected leads','select',YESNO]],
 send_email:[['subject','Subject','text','tok'],['body','Body','textarea','tok'],['category','Message type','select',CATS],['allow_closed','Also for booked / rejected leads','select',YESNO]],
 send_whatsapp_template:[['wa_template','Queue message (Free mode)','select',{welcome:'Welcome',follow_up:'Follow-up',site_visit:'Site Visit'}],['category','Message type','select',CATS],['allow_closed','Also for booked / rejected leads','select',YESNO]],
 notify:[['target','Notify','select',{assignee:'Lead owner',managers:'Owner + Managers'}],['title','Title','text','tok'],['body','Message','textarea','tok']],
 add_note:[['body','Note','textarea','tok']],
 enroll_workflow:[['workflow_id','Workflow ID','number']],remove_workflow:[['workflow_id','Workflow ID','number']],
 webhook:[['url','HTTPS URL','text']]
};
function tokBar(input){var b=el('div','token-bar');TOK.forEach(function(t){var c=el('button','token-chip',t);c.type='button';
 c.addEventListener('click',function(){var a=input.selectionStart==null?input.value.length:input.selectionStart,z=input.selectionEnd==null?a:input.selectionEnd;
  input.value=input.value.slice(0,a)+t+input.value.slice(z);input.focus();input.selectionStart=input.selectionEnd=a+t.length;input.dispatchEvent(new Event('change',{bubbles:true}));});b.appendChild(c);});return b;}
function typedInput(n,def){
 var key=def[0],kind=def[2],opts=def[3],v=n.config[key],i;
 if(n.type==='update_field'){if(key==='field')opts=FLD;else if(n.config.field==='source'){kind='select';opts=SRC;}}
 if(kind==='select'||kind==='stage'){i=el('select');var b=el('option','','—');b.value='';i.appendChild(b);
  if(kind==='stage')addStages(i,v);
  else for(var k in opts){var o=el('option','',opts[k]);o.value=k;if(String(v)===k)o.selected=true;i.appendChild(o);}}
 else if(kind==='textarea'){i=el('textarea');i.rows=3;i.value=v==null?'':v;}
 else if(kind==='auto'){i=el('input');i.value=Array.isArray(v)?v.join(', '):(v==null?'':v);}
 else{i=el('input');if(kind==='number'){i.type='number';i.min=key==='offset_hours'?-720:0;}i.value=v==null?'':v;}
 i.addEventListener('change',function(){var x=i.value;
  if(kind==='number'){if(x==='')delete n.config[key];else n.config[key]=Number(x);}
  else if(kind==='auto'){var op=n.config.operator;if(op==='in'||op==='not_in')n.config[key]=x.split(',').map(function(t){return t.trim();}).filter(Boolean);else n.config[key]=isNaN(x)||x===''?x:Number(x);}
  else{if(x==='')delete n.config[key];else n.config[key]=x;}
  if(n.type==='update_field'&&key==='field')delete n.config.value;
  save();if(key==='operator'||key==='field'){render();return;}
  /* Leave the inspector alone so focus survives tabbing between fields. */
  var card=stage.querySelector('[data-id="'+n.id+'"] small');if(card)card.textContent=(g.nodes[0]===n?'Start · ':'')+nodeHint(n);status();});
 var wrap=el('div','fld');wrap.appendChild(i);if(def[3]==='tok'||opts==='tok'){wrap.appendChild(tokBar(i));}return wrap;
}
function status(){
 var box=document.getElementById('flow-status');if(!box){box=el('div','flow-status');box.id='flow-status';wrap.parentNode.insertBefore(box,wrap);}
 var seen=reach(),issues=[],owner=[],nameBox=document.querySelector('#workflow-form [name=name]');
 if(bad)issues.push('The graph JSON is not valid. Fix it under Advanced graph JSON.');
 if(nameBox&&!nameBox.value.trim())issues.push('Give the workflow a name.');
 if(!g.nodes.length)issues.push('Add at least one step.');
 g.nodes.forEach(function(n){var nm=pretty(n.type)+' ('+n.id+')',from=issues.length;n.config=n.config||{};
  if(window.mycrmFlow)window.mycrmFlow.check(n).forEach(function(t){issues.push(nm+': '+t);});
  if(!seen[n.id])issues.push(nm+' is not connected to the start.');
  if(n.type==='if_else'&&(!n.yes||!n.no))issues.push(nm+' needs both Yes and No paths.');
  else if(n.type!=='end'&&n.type!=='goal'&&n.type!=='if_else'&&n.type!=='switch'&&!n.next)issues.push(nm+' has no next step (flow stops here). Add an End step.');
  EDGES.forEach(function(k){if(n[k]&&!byId(n[k]))issues.push(nm+' points to a missing step.');});
  if(n.type==='change_stage'&&!(n.config&&n.config.stage))issues.push(nm+': choose a stage.');
  if(n.type==='change_stage'&&n.config&&n.config.stage==='rejected'&&!n.config.rejection_reason)issues.push(nm+': Rejected needs a reason.');
  if(n.type==='change_stage'&&n.config&&n.config.stage==='follow_up'&&!n.config.followup_days)issues.push(nm+': Follow-Up needs follow-up days.');
  if(n.type==='wait_delay'&&!(+n.config.minutes||+n.config.hours||+n.config.days||n.config.business_hours))issues.push(nm+': set a delay.');
  for(var i=from;i<issues.length;i++)owner[i]=n.id;
 });
 Array.prototype.forEach.call(stage.querySelectorAll('.flow-node[data-id]'),function(d){
  var mine=issues.filter(function(t,i){return owner[i]===d.dataset.id;}),old=d.querySelector('.fn-err');if(old)old.remove();
  d.classList.toggle('has-error',!!mine.length);d.title=mine.join('\n');
  if(mine.length)d.querySelector('div').appendChild(el('span','fn-err','⚠ '+mine.length+' to fix'));});
 var note=panel&&panel.querySelector('.wf-inline-error');if(note)note.remove();
 var here=issues.filter(function(t,i){return sel&&owner[i]===sel;});
 if(panel&&here.length)panel.insertBefore(el('div','wf-inline-error',here.join(' ')),panel.firstChild);
 box.className='flow-status '+(issues.length?'has-issues':'ok');
 box.innerHTML='';box.appendChild(el('strong','',g.nodes.length+' step'+(g.nodes.length===1?'':'s')+' · '+(issues.length?issues.length+' issue'+(issues.length===1?'':'s'):'ready to test')));
 if(issues.length){var ul=el('ul');issues.slice(0,6).forEach(function(t,i){var li=el('li','',owner[i]?'':t);
  if(owner[i]){var go=el('button','',t);go.type='button';go.addEventListener('click',function(){sel=owner[i];render();});li.appendChild(go);}
  ul.appendChild(li);});box.appendChild(ul);}
 document.dispatchEvent(new CustomEvent('mycrm:flow',{detail:{issues:issues.length}}));
}
function buildPalette(){
 var sel2=document.getElementById('new-node-type');if(!sel2||sel2.getAttribute('data-built'))return;sel2.setAttribute('data-built','1');sel2.innerHTML='';
 var names={conditions:'Conditions',waits:'Wait',actions:'Actions',end:'Finish'};
 Object.keys(REG).forEach(function(k){if(k==='triggers')return;var og=el('optgroup');og.label=names[k]||k;
  REG[k].forEach(function(t){var o=el('option','',pretty(t)+(DESC[t]?' — '+DESC[t]:''));o.value=t;og.appendChild(o);});sel2.appendChild(og);});
}
function cfgInput(n,key){
 var v=n.config[key],isObj=v!==null&&typeof v==='object',i;
 if(key==='stage'||key==='to_stage'){i=el('select');var b=el('option','','—');b.value='';i.appendChild(b);addStages(i,v);}
 else{i=el(key==='message'?'textarea':'input');if(key==='message')i.rows=4;i.value=isObj?JSON.stringify(v):(v===undefined?'':v);} /* a one-line box would drop a funnel message's line breaks */
 i.addEventListener('change',function(){var x=i.value;
  if(isObj){try{n.config[key]=JSON.parse(x);}catch(e){window.mycrmToast&&window.mycrmToast('Invalid JSON for '+key,'error');return;}}
  else if(x!==''&&!isNaN(x)&&typeof v==='number')n.config[key]=Number(x);else n.config[key]=x;save();});
 return i;
}
function inspector(){
 if(!panel){panel=el('div','flow-inspector card');wrap.parentNode.insertBefore(panel,wrap.nextSibling);}
 panel.innerHTML='';
 if(sel==='__t'){panel.appendChild(el('h3','','Trigger'));
  var ts=el('select');(REG.triggers||[]).forEach(function(t){var o=el('option','',pretty(t));o.value=t;if(t===g.trigger.type)o.selected=true;ts.appendChild(o);});
  ts.addEventListener('change',function(){g.trigger={type:ts.value};save();render();});panel.appendChild(field('When this happens',ts));
  var gs=el('select');var o0=el('option','','— no goal —');o0.value='';gs.appendChild(o0);addStages(gs,g.goal&&g.goal.stage);
  gs.addEventListener('change',function(){if(gs.value)g.goal={stage:gs.value};else delete g.goal;save();});panel.appendChild(field('Goal stage (stops the workflow when reached)',gs));
  var re=el('select'),mode=(g.reentry&&g.reentry.mode)||'not_active';
  [['not_active','Any time the lead is not already in it'],['once','Only once per lead'],['cooldown','Again after a cooldown']].forEach(function(m){var o=el('option','',m[1]);o.value=m[0];o.selected=m[0]===mode;re.appendChild(o);});
  re.addEventListener('change',function(){if(re.value==='not_active')delete g.reentry;else{g.reentry={mode:re.value};if(re.value==='cooldown')g.reentry.days=7;}save();render();});
  panel.appendChild(field('Re-enrollment (manual enroll always works)',re));
  if(mode==='cooldown'){var cd=el('input');cd.type='number';cd.min=1;cd.value=g.reentry.days||7;cd.addEventListener('change',function(){g.reentry.days=Math.max(1,parseInt(cd.value,10)||1);cd.value=g.reentry.days;save();});panel.appendChild(field('Cooldown (days)',cd));}
  return;}
 var n=sel&&byId(sel);
 if(!n){panel.appendChild(el('p','muted','Click a step to edit it. Drag steps to move them. Arrows show the flow; red dashed steps are not connected.'));return;}
 n.config=n.config&&typeof n.config==='object'&&!Array.isArray(n.config)?n.config:{};
 panel.appendChild(el('h3','',pretty(n.type)+' · '+n.id));
 var ty=el('select');Object.keys(REG).forEach(function(k){if(k==='triggers')return;var og=el('optgroup');og.label=k;REG[k].forEach(function(t){var o=el('option','',pretty(t));o.value=t;if(t===n.type)o.selected=true;og.appendChild(o);});ty.appendChild(og);});
 ty.addEventListener('change',function(){retype(n,ty.value);save();render();});panel.appendChild(field('Step type',ty));
 var grid=el('div','form-grid');
 var sch=SCHEMA[n.type]||[],known={};
 sch.forEach(function(d){known[d[0]]=1;grid.appendChild(field(d[1],typedInput(n,d)));});
 Object.keys(n.config).forEach(function(k){if(!known[k])grid.appendChild(field(pretty(k),cfgInput(n,k)));});
 if(DESC[n.type])panel.appendChild(el('p','muted',DESC[n.type]));
 panel.appendChild(grid);
 var ak=el('input');ak.placeholder='advanced: custom setting name';var ab=el('button','btn btn-small btn-ghost','Add setting');ab.type='button';
 ab.addEventListener('click',function(){var k=ak.value.trim().replace(/[^a-z0-9_]/gi,'_');if(k&&!(k in n.config)){n.config[k]='';save();render();}});
 var ar=el('div','filters');ar.appendChild(ak);ar.appendChild(ab);panel.appendChild(ar);
 panel.appendChild(el('h4','','Connections'));
 var cg=el('div','form-grid');
 if(n.type==='if_else'){cg.appendChild(field('If yes → go to',nodeSelect(n.yes||'',function(v){n.yes=v;})));cg.appendChild(field('If no → go to',nodeSelect(n.no||'',function(v){n.no=v;})));}
 else if(n.type==='switch'){n.cases=n.cases||{};Object.keys(n.cases).forEach(function(c){cg.appendChild(field('When value = '+c,nodeSelect(n.cases[c],function(v){n.cases[c]=v;})));});
  var ck=el('input');ck.placeholder='new case value';var cb=el('button','btn btn-small btn-ghost','Add case');cb.type='button';
  cb.addEventListener('click',function(){var k=ck.value.trim();if(k&&!(k in n.cases)){n.cases[k]='';save();render();}});
  var cr=el('div','filters');cr.appendChild(ck);cr.appendChild(cb);panel.appendChild(cr);
  cg.appendChild(field('Otherwise → go to',nodeSelect(n.next||'',function(v){n.next=v;})));}
 else if(n.type!=='end'&&n.type!=='goal'){cg.appendChild(field('Then → go to',nodeSelect(n.next||'',function(v){n.next=v;})));
  if(n.type==='wait_event')cg.appendChild(field('On timeout → go to',nodeSelect(n.timeout_next||'',function(v){n.timeout_next=v;})));}
 panel.appendChild(cg);
 var bar=el('div','form-actions');
 var st=el('button','btn btn-small btn-ghost','Make start step');st.type='button';st.addEventListener('click',function(){var i=g.nodes.indexOf(n);g.nodes.splice(i,1);g.nodes.unshift(n);save();render();});
 var ad=el('button','btn btn-small','Add step after this');ad.type='button';ad.addEventListener('click',function(){addNode(n);});
 var del=el('button','btn btn-small btn-danger','Delete step');del.type='button';del.addEventListener('click',function(){removeNode(n);});
 if(g.nodes[0]!==n)bar.appendChild(st);bar.appendChild(ad);bar.appendChild(del);panel.appendChild(bar);
}
function addNode(after){
 var sel2=document.getElementById('new-node-type'),type=sel2?sel2.value:'notify';
 var id=type+'_'+Math.random().toString(36).slice(2,6),n={id:id,type:type,config:{},next:''};
 if(type==='if_else'){n.yes='';n.no='';}if(type==='switch')n.cases={};
 if(after){var ex=after.type==='if_else'?null:after.next;if(after.type!=='end'&&after.type!=='goal'&&after.type!=='if_else'&&after.type!=='switch'){n.next=ex||'';after.next=id;}
  else if(after.type==='if_else'){if(!after.yes)after.yes=id;else if(!after.no)after.no=id;}
  n.x=after.x;n.y=after.y+H+60;}
 g.nodes.push(n);sel=id;save();render();
}
var add=document.getElementById('add-node');
if(add)add.addEventListener('click',function(){addNode(sel&&sel!=='__t'?byId(sel):null);});
var ar=document.getElementById('arrange-nodes');if(ar)ar.addEventListener('click',function(){layout(true);save();render();});
ta.addEventListener('change',function(){var x=parse(true);if(!x){bad=true;ta.classList.add('invalid');window.mycrmToast&&window.mycrmToast('That JSON is not valid, so it was not applied. Your text is kept so you can fix it.','error');status();return;}bad=false;ta.classList.remove('invalid');g=x;render();});
var form=document.getElementById('workflow-form');if(form){form.addEventListener('submit',function(){if(!bad)save();});var nb=form.querySelector('[name=name]');if(nb)nb.addEventListener('input',function(){status();});}
initWrap();buildPalette();g=parse();if(g.nodes.length&&!sel)sel='__t';if(!bad){layout(false);save();}render();
})();


/* Installable app + mobile filters (v1.9.3) */
(function(){
 if('serviceWorker' in navigator&&window.MYCRM_SW){navigator.serviceWorker.register(window.MYCRM_SW.url,{scope:window.MYCRM_SW.scope}).catch(function(){});}
 var deferred=null;
 window.addEventListener('beforeinstallprompt',function(e){e.preventDefault();deferred=e;
  document.querySelectorAll('[data-install-app]').forEach(function(b){b.hidden=false;});
  document.querySelectorAll('[data-install-hint]').forEach(function(h){h.hidden=true;});});
 document.addEventListener('click',function(e){var b=e.target.closest('[data-install-app]');if(!b||!deferred)return;
  deferred.prompt();deferred.userChoice.then(function(){deferred=null;b.hidden=true;});});
 window.addEventListener('appinstalled',function(){document.querySelectorAll('[data-install-app]').forEach(function(b){b.hidden=true;});});
 // Collapsible filters on phones
 var mq=window.matchMedia('(max-width:768px)');
 function setup(){
  if(!mq.matches)return;
  document.querySelectorAll('form.filters,.filters.card').forEach(function(f){
   if(f.dataset.collapsible)return;f.dataset.collapsible='1';
   var n=0;f.querySelectorAll('input:not([type=hidden]):not([type=submit]),select').forEach(function(i){if(i.value&&i.name&&i.name!=='sort'&&i.name!=='page')n++;});
   var btn=document.createElement('button');btn.type='button';btn.className='btn btn-ghost filter-toggle';btn.setAttribute('aria-expanded',n?'true':'false');
   btn.innerHTML='<span>Filters</span>'+(n?'<b class="filter-count">'+n+'</b>':'');
   f.parentNode.insertBefore(btn,f);f.classList.add('is-collapsible');f.hidden=!n;
   btn.addEventListener('click',function(){f.hidden=!f.hidden;btn.setAttribute('aria-expanded',String(!f.hidden));});
  });
 }
 if(document.readyState!=='loading')setup();else document.addEventListener('DOMContentLoaded',setup);
})();


/* WhatsApp buttons: the tap goes straight to WhatsApp (phones and the app open it then); the CRM is told separately. */
(function(){
  function swap(a){
    var i=a.href.indexOf('#wa=');if(i<0)return;
    var to;try{to=atob(a.href.slice(i+4).replace(/-/g,'+').replace(/_/g,'/'));}catch(e){return;}
    if(!/^https:\/\/(wa\.me|web\.whatsapp\.com)\//.test(to))return;
    // Queue cards keep the CRM address: the server must first check quiet hours, opt-out and "already sent".
    if(/[?&]queue=/.test(a.href.slice(0,i)))return;
    a.setAttribute('data-wa-log',a.href.slice(0,i));a.href=to;
  }
  document.querySelectorAll('a[href*="#wa="]').forEach(swap);
  document.addEventListener('click',function(e){
    var a=e.target.closest&&e.target.closest('a[data-wa-log]');
    if(a&&!e.defaultPrevented&&window.fetch)fetch(a.getAttribute('data-wa-log'),{credentials:'same-origin',redirect:'manual',keepalive:true}).catch(function(){});
  });
})();

/* Mobile App page: share + folder presets (v1.9.4) */
document.addEventListener('click',function(e){
 var sh=e.target.closest('[data-share-url]');
 if(sh){var d={title:sh.getAttribute('data-share-title')||'',text:sh.getAttribute('data-share-text')||'',url:sh.getAttribute('data-share-url')};
  if(navigator.share){navigator.share(d).catch(function(){});}
  else{var o=sh.textContent,say=function(t){sh.textContent=t;setTimeout(function(){sh.textContent=o;},1500);};
    window.mycrmCopy(d.text||d.url).then(function(){say('Copied');},function(){say('Copy failed');});}
  return;}
 var ch=e.target.closest('[data-path-set]');
 if(ch){var i=document.getElementById('app-path');if(i){i.value=ch.getAttribute('data-path-set');i.focus();}
  document.querySelectorAll('[data-path-set]').forEach(function(c){c.classList.toggle('active',c===ch);});}
});


/* Sidebar rhythm (v1.9.9): tell CSS how many items to space */
(function(){var s=document.querySelector('.sidebar');if(!s)return;function fit(){var n=0;s.querySelectorAll('nav .nav-item').forEach(function(a){if(a.offsetParent!==null)n++;});if(n)s.style.setProperty('--nav-n',n);}
fit();window.addEventListener('resize',fit);})();

/* v1.12.0 quick call log: chips, auto duration after tel:, sticky bar */
(function(){
  var f=document.getElementById('quick-log'); if(!f) return;
  function field(n){return f.querySelector('[name="'+n+'"]');}
  // Date `days` from today at hh:mm on the CRM site's clock (not the browser's), as a datetime-local value.
  function siteAt(days,h,m){var d=new Date(Date.now()+(parseInt(f.dataset.tzOffset,10)||0)*1000);d.setUTCDate(d.getUTCDate()+days);d.setUTCHours(h,m,0,0);return d.toISOString().slice(0,16);}
  function setSelect(el,val){el.value=val;el.dispatchEvent(new Event('change',{bubbles:true}));var cs=el.closest('label')&&el.closest('label').querySelector('.cs-label,.select-label'); if(cs){cs.textContent=el.options[el.selectedIndex].text;}}
  f.querySelectorAll('.qchips').forEach(function(box){
    // A "today" chip whose time has already passed would be rejected on save.
    box.querySelectorAll('.chip[data-days="0"][data-at]').forEach(function(c){var hm=c.dataset.at.split(':');var now=new Date(Date.now()+(parseInt(f.dataset.tzOffset,10)||0)*1000).toISOString().slice(0,16);c.disabled=siteAt(0,+hm[0],+hm[1])<=now;});
    box.addEventListener('click',function(e){
      var b=e.target.closest('.chip'); if(!b) return;
      var t=box.dataset.target, el=field(t); if(!el) return;
      box.querySelectorAll('.chip').forEach(function(c){c.classList.remove('on');}); b.classList.add('on');
      f.dataset.dirty='1'; // a chip tap fires no trusted input event, but it is unsaved input
      if(t==='disposition'){ setSelect(el,b.dataset.val);
        if(b.dataset.val==='rnr'||b.dataset.val==='busy'||b.dataset.val==='wrong_number'){var du=field('duration_minutes'); if(du&&!(parseFloat(du.value)>0)) du.value='0';}
      } else if(t==='duration_minutes'){ el.value=b.dataset.val; }
      else if(t==='next_followup_at'){ var hm=b.dataset.at.split(':'); el.value=siteAt(parseInt(b.dataset.days,10),+hm[0],+hm[1]); delete el.dataset.auto; }
    });
  });
  // Outcomes that need a callback fill tomorrow 11:00. Changing the outcome removes that date again, unless the user set it.
  var outcome=field('disposition'),followUp=field('next_followup_at');
  if(outcome&&followUp){
    followUp.addEventListener('input',function(){delete followUp.dataset.auto;});
    outcome.addEventListener('change',function(){
      if(['call_later','callback','rnr','busy'].indexOf(outcome.value)>-1){
        if(!followUp.value){followUp.value=siteAt(1,11,0);followUp.dataset.auto=followUp.value;}
      }else if(followUp.dataset.auto){
        if(followUp.value===followUp.dataset.auto) followUp.value='';
        delete followUp.dataset.auto;
      }
    });
  }
  // Remember when a phone call started; on return, fill the length and open the form.
  document.querySelectorAll('[data-call]').forEach(function(a){a.addEventListener('click',function(){try{sessionStorage.setItem('mycrmCallStart',String(Date.now()));}catch(e){}});});
  document.addEventListener('visibilitychange',function(){
    if(document.visibilityState!=='visible') return;
    var t; try{t=parseInt(sessionStorage.getItem('mycrmCallStart')||'0',10);sessionStorage.removeItem('mycrmCallStart');}catch(e){return;}
    if(!t) return; var mins=(Date.now()-t)/60000; if(mins<0.2||mins>180) return;
    var du=field('duration_minutes'); if(du) du.value=(Math.round(mins*2)/2).toFixed(1).replace(/\.0$/,'');
    f.classList.add('flash'); f.scrollIntoView({behavior:'smooth',block:'center'}); setTimeout(function(){f.classList.remove('flash');},2500);
  });
  document.querySelectorAll('[data-log]').forEach(function(a){a.addEventListener('click',function(e){e.preventDefault();f.scrollIntoView({behavior:'smooth',block:'center'});var n=field('notes'); if(n) n.focus({preventScroll:true});});});
})();

/* v1.12.1 back button */
(function(){
  var b=document.getElementById('crm-back'); if(!b) return;
  var home=(document.querySelector('.sidebar a[href]')||{}).href||'/crm/';
  var path=location.pathname.replace(/\/+$/,'');
  var isHome=/\/crm$/.test(path);
  if(isHome){ b.hidden=true; return; }
  b.addEventListener('click',function(){
    var ref=document.referrer, same=false;
    try{ same=ref&&new URL(ref).origin===location.origin; }catch(e){}
    if(same && history.length>1){ history.back(); } else { location.href=home; }
  });
})();

/* v1.14 help icons + quick help panel */
(function(){
  var pop=document.getElementById('hlp-pop');
  if(pop){
    var cur=null;
    var hide=function(){if(!cur)return;cur.setAttribute('aria-expanded','false');cur.removeAttribute('aria-describedby');pop.hidden=true;cur=null;};
    var show=function(b){
      if(cur===b){hide();return;} hide();
      pop.textContent=b.getAttribute('data-hlp');pop.hidden=false;
      b.setAttribute('aria-expanded','true');b.setAttribute('aria-describedby','hlp-pop');cur=b;
      var r=b.getBoundingClientRect(),pw=pop.offsetWidth,ph=pop.offsetHeight;
      var left=Math.max(12,Math.min(r.left+r.width/2-pw/2,innerWidth-pw-12));
      var top=r.bottom+8;if(top+ph>innerHeight-12)top=Math.max(12,r.top-ph-8);
      pop.style.left=left+'px';pop.style.top=top+'px';
    };
    document.addEventListener('click',function(e){
      var b=e.target.closest&&e.target.closest('.hlp');
      if(b){e.preventDefault();e.stopPropagation();show(b);return;}
      if(!e.target.closest('#hlp-pop'))hide();
    },true);
    document.addEventListener('keydown',function(e){if(e.key==='Escape'&&cur){var b=cur;hide();b.focus();}});
    addEventListener('scroll',hide,{passive:true});addEventListener('resize',hide);
  }
  var fab=document.getElementById('help-fab'),panel=document.getElementById('help-panel'),close=document.getElementById('help-close');
  if(fab&&panel){
    var setOpen=function(o,stay){panel.hidden=!o;fab.setAttribute('aria-expanded',o?'true':'false');if(o){var f=panel.querySelector('summary');if(f)f.focus();}else if(!stay){fab.focus();}};
    fab.addEventListener('click',function(){setOpen(panel.hidden);});
    if(close)close.addEventListener('click',function(){setOpen(false);});
    document.addEventListener('keydown',function(e){if(e.key==='Escape'&&!panel.hidden)setOpen(false);});
    // A click elsewhere closes the panel but leaves focus where the user clicked.
    document.addEventListener('click',function(e){if(!panel.hidden&&!e.target.closest('#help-panel')&&!e.target.closest('#help-fab'))setOpen(false,true);});
  }
})();

// Show money inputs in words below the field, e.g. 550000 -> "₹ 5 Lakh 50 Thousand".
(function(){
  var sel='input[name="budget_min"],input[name="budget_max"],input[name="deal_value"],input[name="price"],input[name="bk_amount"],input[name$="[revenue]"],#stage-deal';
  function words(n){
    var out=[];
    [[1e7,'Crore'],[1e5,'Lakh'],[1e3,'Thousand'],[100,'Hundred']].forEach(function(u){
      var q=Math.floor(n/u[0]);
      if(q){out.push((q>=1000?words(q):q)+' '+u[1]);n%=u[0];}
    });
    if(n)out.push(n);
    return out.join(' ');
  }
  function show(input){
    var hint=input.parentNode.querySelector('.amount-words');
    if(!hint){
      hint=document.createElement('small');hint.className='amount-words';
      input.insertAdjacentElement('afterend',hint);
    }
    var n=Math.floor(Number(String(input.value).replace(/,/g,''))); // inputs may carry digit grouping
    hint.textContent=n>0&&isFinite(n)?'₹ '+words(n):'';
  }
  document.querySelectorAll(sel).forEach(show);
  document.addEventListener('input',function(e){if(e.target.matches(sel))show(e.target);});
})();

/* Lead Sources: bring the chosen source tab into view in the scrolling strip. */
(function(){
  var on=document.querySelector('.ls-tab.active');
  if(on) on.parentNode.scrollLeft=on.offsetLeft-on.parentNode.offsetLeft-12;
})();
