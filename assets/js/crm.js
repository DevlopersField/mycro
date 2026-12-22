(function(){

  window.mycrmToast=function(message,type){
    var region=document.getElementById('client-toasts');
    if(!region){region=document.createElement('div');region.id='client-toasts';region.className='client-toasts';
      region.setAttribute('aria-live','polite');document.body.appendChild(region);}
    var el=document.createElement('div');el.className='client-toast'+(type==='error'?' error':'');
    el.setAttribute('role',type==='error'?'alert':'status');el.textContent=message;region.appendChild(el);
    setTimeout(function(){el.remove();},5200);
  };
  function toast(message,type){window.mycrmToast(message,type);}

  document.querySelectorAll('form').forEach(function(form){
    if(form.querySelector('input[name="action"][value="mycrms_save_settings"]')){
      form.dataset.initial=Array.from(form.elements).map(function(el){
        return (el.type==='checkbox'||el.type==='radio')?(el.checked?'1':'0'):el.value;}).join('\u0001');
      var n0=document.getElementById('unsaved-note');if(n0)n0.hidden=true;
    }
    form.addEventListener('submit',function(){
      var btn=form.querySelector('button[type="submit"],input[type="submit"]');
      if(btn&&!form.hasAttribute('data-no-loading')){btn.classList.add('is-loading');btn.disabled=true;}
    });
    form.addEventListener('input',function(e){if(!e.isTrusted)return;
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
    if(document.querySelector('form[data-dirty="1"]')){e.preventDefault();e.returnValue='';}
  });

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
      if(navigator.clipboard){navigator.clipboard.writeText(value).then(function(){toast('Copied.');});}
      else{input.select&&input.select();document.execCommand('copy');toast('Copied.');}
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
    function update(){if(meta)meta.textContent=area.value.length+' characters · Preview: '+
      area.value.replace('{name}','Ramesh').replace('{property}','3 BHK in Andheri').replace('{business_number}','+91 98765 43210');}
    area.addEventListener('input',update);update();
  });
  document.querySelectorAll('[data-tabs]').forEach(function(group){
    var buttons=group.querySelectorAll('[data-tab-button]');
    buttons.forEach(function(btn){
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
    });
    document.addEventListener('click',function(e){
      if(moreSheet.classList.contains('open')&&!moreSheet.contains(e.target)&&e.target!==moreBtn&&!moreBtn.contains(e.target)){
        moreSheet.classList.remove('open');moreBtn.setAttribute('aria-expanded','false');
      }
    });
  }
  var themeBtn=document.getElementById('theme-toggle');
  if(themeBtn){
    themeBtn.addEventListener('click',function(){
      var next=document.documentElement.getAttribute('data-theme')==='dark'?'light':'dark';
      document.documentElement.setAttribute('data-theme',next);
      var body=new URLSearchParams();body.append('action','mycrms_theme');
      body.append('_wpnonce',themeBtn.getAttribute('data-nonce'));body.append('theme',next);
      fetch(themeBtn.getAttribute('data-ajax'),{method:'POST',credentials:'same-origin',
        headers:{'Content-Type':'application/x-www-form-urlencoded'},body:body.toString()})
        .then(function(){toast(next==='dark'?'Dark mode on.':'Light mode on.');});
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
    teamSearch.addEventListener('input',function(){
      var q=teamSearch.value.toLowerCase();
      document.querySelectorAll('.user-row').forEach(function(row){
        row.style.display=row.textContent.toLowerCase().indexOf(q)>-1?'':'none';
      });
    });
  }

  var all=document.getElementById('select-all');
  function updateCount(){
    var n=document.querySelectorAll('.lead-check:checked').length;
    var el=document.getElementById('bulk-count');
    if(el) el.textContent=n+' selected';
    var bar=document.querySelector('.bulk-bar');
    if(bar) bar.classList.toggle('has-selection', n>0);
    var bulkBtn=document.getElementById('bulk-assign-button');if(bulkBtn)bulkBtn.disabled=n===0;
  }
  if(all){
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

  function updateCounts(){
    board.querySelectorAll('.kanban-col').forEach(function(col){
      var count=col.querySelectorAll('.kanban-card').length;
      var badge=col.querySelector('h3 span');
      if(badge) badge.textContent=count;
    });
  }
  function sendStage(leadId,stage,card,targetCol,extra){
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
          updateCounts();
          if(res.data&&res.data.previous_stage&&card&&previousCol){
            var region=document.getElementById('client-toasts');
            if(region){
              var undo=document.createElement('div');undo.className='client-toast';
              undo.innerHTML='Stage updated. <button type="button" class="btn btn-small btn-ghost">Undo</button>';
              undo.querySelector('button').addEventListener('click',function(){
                undo.remove();sendStage(leadId,res.data.previous_stage,card,previousCol,{});
              });
              region.appendChild(undo);setTimeout(function(){undo.remove();},8000);
            }
          }
        }else{
          toast((res.data&&res.data.message)||'Stage change failed.','error');
        }
      })
      .catch(function(){toast('Network error. Refresh the page and try again.','error');});
  }
  function requestStage(leadId,stage,card,targetCol){
    if(['rejected','follow_up','site_visit_scheduled','booked'].indexOf(stage)===-1){
      sendStage(leadId,stage,card,targetCol,{});
      return;
    }
    if(!dialog||typeof dialog.showModal!=='function'){
      toast('Open the lead to complete this stage change.','error');
      return;
    }
    pending={leadId:leadId,stage:stage,card:card,targetCol:targetCol};
    document.getElementById('stage-dialog-title').textContent=
      stage==='rejected'?'Reject Lead':stage==='booked'?'Mark Booked':'Schedule Date';
    document.getElementById('stage-reason-wrap').style.display=stage==='rejected'?'flex':'none';
    document.getElementById('stage-date-wrap').style.display=
      (stage==='follow_up'||stage==='site_visit_scheduled')?'flex':'none';
    document.getElementById('stage-deal-wrap').style.display=stage==='booked'?'flex':'none';
    dialog.showModal();
  }
  if(dialog){
    dialog.addEventListener('close',function(){
      if(dialog.returnValue!=='confirm'||!pending) { pending=null; return; }
      var extra={};
      if(pending.stage==='rejected') extra.rejection_reason=document.getElementById('stage-reason').value;
      if(pending.stage==='follow_up') extra.next_followup_at=document.getElementById('stage-date').value.replace('T',' ');
      if(pending.stage==='site_visit_scheduled') extra.site_visit_at=document.getElementById('stage-date').value.replace('T',' ');
      if(pending.stage==='booked') extra.deal_value=document.getElementById('stage-deal').value;
      if((pending.stage==='follow_up'||pending.stage==='site_visit_scheduled')&&!document.getElementById('stage-date').value){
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
      requestStage(select.getAttribute('data-lead'),select.value,card,col);
      select.value='';
    });
  });
  board.querySelectorAll('.kanban-col').forEach(function(col){
    col.addEventListener('dragover',function(e){e.preventDefault();col.classList.add('drag-over');});
    col.addEventListener('dragleave',function(){col.classList.remove('drag-over');});
    col.addEventListener('drop',function(e){
      e.preventDefault();col.classList.remove('drag-over');
      if(!dragged) return;
      requestStage(dragged.getAttribute('data-lead'),col.getAttribute('data-stage'),dragged,col);
    });
  });
})();

/* Automation node-list builder */
(function(){
  var graphEl=document.getElementById('graph-json');
  var list=document.getElementById('node-list');
  if(!graphEl||!list) return;
  function parse(){try{return JSON.parse(graphEl.value);}catch(e){return {version:1,trigger:{type:'lead_created'},nodes:[]};}}
  function sync(graph){graphEl.value=JSON.stringify(graph,null,2);render(graph);}
  function render(graph){
    list.innerHTML='';
    (graph.nodes||[]).forEach(function(node,index){
      var card=document.createElement('section');card.className='card node-card';
      card.innerHTML='<div class="page-head"><div><strong></strong><small class="muted"></small></div></div>';
      card.querySelector('strong').textContent=node.id+' · '+node.type.replace(/_/g,' ');
      card.querySelector('small').textContent='Next: '+(node.next||'end');
      var config=document.createElement('label');config.textContent='Config JSON';
      var area=document.createElement('textarea');area.rows=3;area.value=JSON.stringify(node.config||{});
      area.addEventListener('change',function(){
        try{node.config=JSON.parse(area.value||'{}');graphEl.value=JSON.stringify(graph,null,2);}
        catch(e){window.mycrmToast('Invalid config JSON for '+node.id,'error');}
      });
      config.appendChild(area);card.appendChild(config);
      var next=document.createElement('label');next.textContent='Next node ID';
      var input=document.createElement('input');input.value=node.next||'';
      input.addEventListener('change',function(){node.next=input.value.trim();graphEl.value=JSON.stringify(graph,null,2);});
      next.appendChild(input);card.appendChild(next);
      var del=document.createElement('button');del.type='button';del.className='btn btn-small btn-ghost';del.textContent='Delete Node';
      del.addEventListener('click',function(){graph.nodes.splice(index,1);sync(graph);});
      card.appendChild(del);list.appendChild(card);
    });
  }
  var add=document.getElementById('add-node');
  if(add)add.addEventListener('click',function(){
    var graph=parse();var type=document.getElementById('new-node-type').value;
    var id=type+'_'+Math.random().toString(36).slice(2,7);
    graph.nodes=graph.nodes||[];graph.nodes.push({id:id,type:type,config:{},next:''});sync(graph);
  });
  graphEl.addEventListener('change',function(){render(parse());});
  render(parse());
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
})();

document.addEventListener('submit',function(e){
 var f=e.target;if(!f.querySelector('[data-ajax-update]'))return;e.preventDefault();
 var btn=f.querySelector('button');btn.disabled=true;btn.textContent='Checking...';
 var status=document.getElementById('update-check-status');
 if(status)status.textContent='Checking for updates...';
 var c=new AbortController();var timer=setTimeout(function(){c.abort();},12000);
 fetch(f.action.replace('admin-post.php','admin-ajax.php'),{method:'POST',body:new FormData(f),signal:c.signal,credentials:'same-origin'})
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

(function(){var c=document.getElementById('flow-canvas'),t=document.getElementById('graph-json');if(!c||!t)return;
function render(){try{var g=JSON.parse(t.value),nodes=g.nodes||{};c.querySelectorAll('.flow-node').forEach(function(n){n.remove();});
var svg=c.querySelector('.flow-lines');svg.innerHTML='';var ids=Object.keys(nodes),pos={};
ids.forEach(function(id,i){var n=nodes[id],x=n.x||60+(i%3)*260,y=n.y||50+Math.floor(i/3)*150;pos[id]=[x+95,y+70];
var d=document.createElement('div');d.className='flow-node';d.style.left=x+'px';d.style.top=y+'px';
d.innerHTML='<strong></strong><small></small>';d.querySelector('strong').textContent=n.label||n.type||id;d.querySelector('small').textContent=n.type||'';
d.onpointerdown=function(e){var sx=e.clientX-x,sy=e.clientY-y;function mv(ev){x=ev.clientX-sx;y=ev.clientY-sy;d.style.left=x+'px';d.style.top=y+'px';}
function up(){document.removeEventListener('pointermove',mv);document.removeEventListener('pointerup',up);n.x=x;n.y=y;t.value=JSON.stringify(g,null,2);render();}
document.addEventListener('pointermove',mv);document.addEventListener('pointerup',up);};c.appendChild(d);});
ids.forEach(function(id){var n=nodes[id];[n.next,n.yes,n.no].forEach(function(to){if(to&&pos[to]){var l=document.createElementNS('http://www.w3.org/2000/svg','path');
l.setAttribute('d','M'+pos[id][0]+' '+pos[id][1]+' C '+pos[id][0]+' '+(pos[id][1]+50)+', '+pos[to][0]+' '+(pos[to][1]-50)+', '+pos[to][0]+' '+pos[to][1]);
l.setAttribute('fill','none');l.setAttribute('stroke','#5b3df5');l.setAttribute('stroke-width','2');svg.appendChild(l);}});});
}catch(e){}}
t.addEventListener('change',render);render();})();

document.querySelectorAll('textarea[name*="template"]').forEach(function(t){
 var bar=document.createElement('div');bar.className='token-bar';
 ['{name}','{phone}','{property}','{business_number}','{site_visit_at}','{followup_at}'].forEach(function(tok){
  var b=document.createElement('button');b.type='button';b.className='token-chip';b.textContent=tok;
  b.onclick=function(){var s=t.selectionStart||t.value.length,e=t.selectionEnd||s;
   t.value=t.value.slice(0,s)+tok+t.value.slice(e);t.focus();t.selectionStart=t.selectionEnd=s+tok.length;
   t.dispatchEvent(new Event('input',{bubbles:true}));};
  bar.appendChild(b);});
 t.parentNode.insertBefore(bar,t);
});
