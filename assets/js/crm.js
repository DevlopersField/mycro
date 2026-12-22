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
var W=200,H=74,NS='http://www.w3.org/2000/svg',g,sel=null;
var ICON={triggers:'⚡',conditions:'⑂',waits:'⏱',actions:'▶',end:'■'};
var EDGES=['next','yes','no','timeout_next'];
function kindOf(t){for(var k in REG){if(REG[k].indexOf(t)>-1)return k;}return 'actions';}
function pretty(t){return String(t||'').replace(/_/g,' ');}
function parse(){try{var x=JSON.parse(ta.value);if(!x||typeof x!=='object')throw 0;if(!Array.isArray(x.nodes))x.nodes=[];if(!x.trigger)x.trigger={type:'lead_created'};x.version=1;return x;}catch(e){return {version:1,trigger:{type:'lead_created'},nodes:[]};}}
function save(){ta.value=JSON.stringify(g,null,2);}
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
var stage,svg,panel;
function build(){
 cv.innerHTML='';stage=el('div','flow-stage');svg=svgEl('svg',{class:'flow-lines'});
 var defs=svgEl('defs',{});var m=svgEl('marker',{id:'flow-arrow',viewBox:'0 0 10 10',refX:'9',refY:'5',markerWidth:'7',markerHeight:'7',orient:'auto-start-reverse'});
 m.appendChild(svgEl('path',{d:'M0 0L10 5L0 10z',fill:'#6d5df6'}));defs.appendChild(m);svg.appendChild(defs);
 stage.appendChild(svg);cv.appendChild(stage);
}
function reach(){var seen={},q=g.nodes[0]?[g.nodes[0].id]:[];while(q.length){var id=q.shift();if(seen[id])continue;seen[id]=1;var n=byId(id);if(n)outs(n).forEach(function(e){q.push(e[1]);});}return seen;}
function render(){
 layout(false);build();var seen=reach(),maxX=700,maxY=420;
 // trigger pseudo-node
 var first=g.nodes[0],tx=first?first.x:260,tn=el('div','flow-node flow-trigger'+(sel==='__t'?' is-sel':''));
 tn.style.left=tx+'px';tn.style.top='24px';tn.innerHTML='<span class="fn-ico">⚡</span><div><strong></strong><small>Trigger</small></div>';
 tn.querySelector('strong').textContent=pretty(g.trigger.type);
 tn.addEventListener('click',function(){sel='__t';render();});stage.appendChild(tn);
 var pos={};
 g.nodes.forEach(function(n,i){
  var k=kindOf(n.type),d=el('div','flow-node k-'+k+(sel===n.id?' is-sel':'')+(seen[n.id]?'':' is-orphan'));
  d.style.left=n.x+'px';d.style.top=n.y+'px';d.dataset.id=n.id;
  d.innerHTML='<span class="fn-ico"></span><div><strong></strong><small></small></div>';
  d.querySelector('.fn-ico').textContent=ICON[k]||'▶';d.querySelector('strong').textContent=pretty(n.type);
  d.querySelector('small').textContent=(i===0?'Start · ':'')+n.id;
  pos[n.id]=n;maxX=Math.max(maxX,n.x+W+60);maxY=Math.max(maxY,n.y+H+80);
  d.addEventListener('pointerdown',function(e){
   if(e.button)return;var sx=e.clientX-n.x,sy=e.clientY-n.y,moved=false;d.setPointerCapture(e.pointerId);
   function mv(ev){var nx=Math.max(0,Math.round(ev.clientX-sx)),ny=Math.max(60,Math.round(ev.clientY-sy));
    if(Math.abs(nx-n.x)+Math.abs(ny-n.y)>3)moved=true;n.x=nx;n.y=ny;d.style.left=nx+'px';d.style.top=ny+'px';lines();}
   function up(){d.removeEventListener('pointermove',mv);d.removeEventListener('pointerup',up);save();
    if(!moved){sel=n.id;render();}else{render();}}
   d.addEventListener('pointermove',mv);d.addEventListener('pointerup',up);});
  stage.appendChild(d);
 });
 stage.style.width=maxX+'px';stage.style.height=maxY+'px';svg.setAttribute('width',maxX);svg.setAttribute('height',maxY);
 lines();inspector();status();
 if(!g.nodes.length){var em=el('div','flow-empty','No steps yet. Use “Add Node” below.');stage.appendChild(em);}
}
function lines(){
 Array.prototype.slice.call(svg.querySelectorAll('.flow-edge,.flow-label')).forEach(function(e){e.remove();});
 function edge(x1,y1,x2,y2,label,color){
  var dy=Math.max(40,Math.abs(y2-y1)/2),p=svgEl('path',{class:'flow-edge',d:'M'+x1+' '+y1+' C '+x1+' '+(y1+dy)+', '+x2+' '+(y2-dy)+', '+x2+' '+y2,fill:'none',stroke:color||'#6d5df6','stroke-width':2,'marker-end':'url(#flow-arrow)'});
  svg.appendChild(p);
  if(label){var t=svgEl('text',{class:'flow-label',x:x1+(x2-x1)*0.82,y:y1+(y2-y1)*0.82-8,'text-anchor':'middle'});t.textContent=label;svg.appendChild(t);}
 }
 if(g.nodes[0])edge(g.nodes[0].x+W/2,24+H-14,g.nodes[0].x+W/2,g.nodes[0].y,'');
 g.nodes.forEach(function(n){var o=outs(n);
  o.forEach(function(e,i){var t=byId(e[1]);if(!t)return;
   var lab=e[0]==='next'?'':e[0]==='yes'?'Yes':e[0]==='no'?'No':e[0]==='timeout_next'?'Timeout':e[0].replace('case:','');
   var col=e[0]==='yes'?'#12a150':e[0]==='no'?'#d92d20':'#6d5df6';
   var sx=n.x+W/2+(o.length>1?(i-(o.length-1)/2)*44:0);
   edge(sx,n.y+H-14,t.x+W/2,t.y,lab,col);});});
}
function field(label,node){var l=el('label','',label);l.appendChild(node);return l;}
function nodeSelect(cur,onc,allowBlank){var s=el('select');var o=el('option','','— none (end) —');o.value='';s.appendChild(o);
 g.nodes.forEach(function(n){var op=el('option','',pretty(n.type)+' · '+n.id);op.value=n.id;if(n.id===cur)op.selected=true;s.appendChild(op);});
 s.addEventListener('change',function(){onc(s.value);save();render();});return s;}

var REASONS={price_high:'Price high',no_budget:'No budget',not_interested:'Not interested',no_requirement:'No requirement',timing:'Timing',competitor:'Competitor',already_purchased:'Already purchased',no_response:'No response',location:'Location',not_fit:'Not fit',loan_issue:'Loan issue',other:'Other'};
var FIELDS={stage:'Stage',source:'Source',city:'City',budget:'Budget',rejection_reason:'Rejection reason',disposition:'Last call disposition',days_in_stage:'Days in stage',call_count:'Call count',opt_in:'WhatsApp opt-in (1/0)',tag:'Tag'};
var OPS={equals:'equals',not_equals:'does not equal','in':'is one of',not_in:'is not one of',gt:'greater than',gte:'at least',lt:'less than',lte:'at most',contains:'contains'};
var TOK=['{name}','{phone}','{property}','{business_number}','{site_visit_at}','{followup_at}'];
var DESC={wait_delay:'Pause for minutes / hours / days',wait_until:'Pause until a lead date',wait_event:'Pause until an event happens',if_else:'Branch Yes / No on a lead field',switch:'Branch by the value of a field',assign:'Round-robin or least-loaded owner',change_stage:'Move lead to a stage',add_tag:'Add a tag',remove_tag:'Remove a tag',create_followup:'Create a follow-up task',send_email:'Email the lead (quiet hours + opt-out)',send_whatsapp_template:'WhatsApp template or click-to-chat task',notify:'Internal notification',add_note:'Write a timeline note',enroll_workflow:'Start another workflow',remove_workflow:'Exit another workflow',webhook:'POST to an allow-listed URL',goal:'Goal reached',end:'End of the workflow'};
var CATS={utility:'Utility (service message)',marketing:'Marketing (7-day cap)'};
var SCHEMA={
 wait_delay:[['minutes','Minutes','number'],['hours','Hours','number'],['days','Days','number']],
 wait_until:[['field','Lead date','select',{site_visit_at:'Site visit date',next_followup_at:'Next follow-up date'}],['offset_hours','Offset hours (negative = before)','number']],
 wait_event:[['event','Wait for event','select',{lead_assigned:'Lead assigned',stage_changed:'Stage changed',call_logged:'Call logged',site_visit_done:'Site visit done',site_visit_scheduled:'Site visit scheduled'}],['timeout_hours','Timeout (hours)','number']],
 if_else:[['field','Check field','select',FIELDS],['operator','Operator','select',OPS],['value','Value (comma-separated for “is one of”)','auto']],
 'switch':[['field','Switch on field','select',FIELDS]],
 assign:[['mode','Assignment mode','select',{round_robin:'Round-robin',least_loaded:'Least loaded'}],['team_id','Team ID (optional pool)','number'],['user_id','Fixed user ID (optional)','number']],
 change_stage:[['stage','Move to stage','stage'],['rejection_reason','Rejection reason (if Rejected)','select',REASONS],['followup_days','Follow-up in days (if Follow-Up)','number']],
 add_tag:[['tag','Tag','text']],remove_tag:[['tag','Tag','text']],
 create_followup:[['title','Task title','text','tok'],['days','Due in days','number']],
 send_email:[['subject','Subject','text','tok'],['body','Body','textarea','tok'],['category','Message type','select',CATS]],
 send_whatsapp_template:[['category','Message type','select',CATS]],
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
 if(kind==='select'||kind==='stage'){var map=kind==='stage'?STG:opts;i=el('select');var b=el('option','','—');b.value='';i.appendChild(b);
  for(var k in map){var o=el('option','',map[k]);o.value=k;if(String(v)===k)o.selected=true;i.appendChild(o);}}
 else if(kind==='textarea'){i=el('textarea');i.rows=3;i.value=v==null?'':v;}
 else if(kind==='auto'){i=el('input');i.value=Array.isArray(v)?v.join(', '):(v==null?'':v);}
 else{i=el('input');if(kind==='number'){i.type='number';i.min=key==='offset_hours'?-720:0;}i.value=v==null?'':v;}
 i.addEventListener('change',function(){var x=i.value;
  if(kind==='number'){if(x==='')delete n.config[key];else n.config[key]=Number(x);}
  else if(kind==='auto'){var op=n.config.operator;if(op==='in'||op==='not_in')n.config[key]=x.split(',').map(function(t){return t.trim();}).filter(Boolean);else n.config[key]=isNaN(x)||x===''?x:Number(x);}
  else{if(x==='')delete n.config[key];else n.config[key]=x;}
  save();if(key==='operator'||key==='field'){render();}});
 var wrap=el('div','fld');wrap.appendChild(i);if(def[3]==='tok'||opts==='tok'){wrap.appendChild(tokBar(i));}return wrap;
}
function status(){
 var box=document.getElementById('flow-status');if(!box){box=el('div','flow-status');box.id='flow-status';cv.parentNode.insertBefore(box,cv);}
 var seen=reach(),issues=[];
 if(!g.nodes.length)issues.push('Add at least one step.');
 g.nodes.forEach(function(n){var nm=pretty(n.type)+' ('+n.id+')';
  if(!seen[n.id])issues.push(nm+' is not connected to the start.');
  if(n.type==='if_else'&&(!n.yes||!n.no))issues.push(nm+' needs both Yes and No paths.');
  else if(n.type!=='end'&&n.type!=='goal'&&n.type!=='if_else'&&n.type!=='switch'&&!n.next)issues.push(nm+' has no next step (flow stops here). Add an End step.');
  EDGES.forEach(function(k){if(n[k]&&!byId(n[k]))issues.push(nm+' points to a missing step.');});
  if(n.type==='change_stage'&&!(n.config&&n.config.stage))issues.push(nm+': choose a stage.');
  if(n.type==='change_stage'&&n.config&&n.config.stage==='rejected'&&!n.config.rejection_reason)issues.push(nm+': Rejected needs a reason.');
  if(n.type==='change_stage'&&n.config&&n.config.stage==='follow_up'&&!n.config.followup_days)issues.push(nm+': Follow-Up needs follow-up days.');
  if(n.type==='wait_delay'&&!(+n.config.minutes||+n.config.hours||+n.config.days))issues.push(nm+': set a delay.');
 });
 box.className='flow-status '+(issues.length?'has-issues':'ok');
 box.innerHTML='';box.appendChild(el('strong','',g.nodes.length+' step'+(g.nodes.length===1?'':'s')+' · '+(issues.length?issues.length+' issue'+(issues.length===1?'':'s'):'ready to test')));
 if(issues.length){var ul=el('ul');issues.slice(0,6).forEach(function(t){ul.appendChild(el('li','',t));});box.appendChild(ul);}
}
function buildPalette(){
 var sel2=document.getElementById('new-node-type');if(!sel2||sel2.getAttribute('data-built'))return;sel2.setAttribute('data-built','1');sel2.innerHTML='';
 var names={conditions:'Conditions',waits:'Wait',actions:'Actions',end:'Finish'};
 Object.keys(REG).forEach(function(k){if(k==='triggers')return;var og=el('optgroup');og.label=names[k]||k;
  REG[k].forEach(function(t){var o=el('option','',pretty(t)+(DESC[t]?' — '+DESC[t]:''));o.value=t;og.appendChild(o);});sel2.appendChild(og);});
}
function cfgInput(n,key){
 var v=n.config[key],isObj=v!==null&&typeof v==='object',i;
 if(key==='stage'||key==='to_stage'){i=el('select');var b=el('option','','—');b.value='';i.appendChild(b);for(var s in STG){var o=el('option','',STG[s]);o.value=s;if(v===s)o.selected=true;i.appendChild(o);}}
 else{i=el('input');i.value=isObj?JSON.stringify(v):(v===undefined?'':v);}
 i.addEventListener('change',function(){var x=i.value;
  if(isObj){try{n.config[key]=JSON.parse(x);}catch(e){window.mycrmToast&&window.mycrmToast('Invalid JSON for '+key,'error');return;}}
  else if(x!==''&&!isNaN(x)&&typeof v==='number')n.config[key]=Number(x);else n.config[key]=x;save();});
 return i;
}
function inspector(){
 if(!panel){panel=el('div','flow-inspector card');cv.parentNode.insertBefore(panel,cv.nextSibling);}
 panel.innerHTML='';
 if(sel==='__t'){panel.appendChild(el('h3','','Trigger'));
  var ts=el('select');(REG.triggers||[]).forEach(function(t){var o=el('option','',pretty(t));o.value=t;if(t===g.trigger.type)o.selected=true;ts.appendChild(o);});
  ts.addEventListener('change',function(){g.trigger={type:ts.value};save();render();});panel.appendChild(field('When this happens',ts));
  var gs=el('select');var o0=el('option','','— no goal —');o0.value='';gs.appendChild(o0);for(var s in STG){var o=el('option','',STG[s]);o.value=s;if(g.goal&&g.goal.stage===s)o.selected=true;gs.appendChild(o);}
  gs.addEventListener('change',function(){if(gs.value)g.goal={stage:gs.value};else delete g.goal;save();});panel.appendChild(field('Goal stage (stops the workflow when reached)',gs));return;}
 var n=sel&&byId(sel);
 if(!n){panel.appendChild(el('p','muted','Click a step to edit it. Drag steps to move them. Arrows show the flow; red dashed steps are not connected.'));return;}
 n.config=n.config&&typeof n.config==='object'&&!Array.isArray(n.config)?n.config:{};
 panel.appendChild(el('h3','',pretty(n.type)+' · '+n.id));
 var ty=el('select');Object.keys(REG).forEach(function(k){if(k==='triggers')return;var og=el('optgroup');og.label=k;REG[k].forEach(function(t){var o=el('option','',pretty(t));o.value=t;if(t===n.type)o.selected=true;og.appendChild(o);});ty.appendChild(og);});
 ty.addEventListener('change',function(){n.type=ty.value;save();render();});panel.appendChild(field('Step type',ty));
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
 var del=el('button','btn btn-small btn-danger','Delete step');del.type='button';del.addEventListener('click',function(){
  g.nodes=g.nodes.filter(function(x){return x!==n;});g.nodes.forEach(function(x){EDGES.forEach(function(k){if(x[k]===n.id)x[k]='';});if(x.cases)Object.keys(x.cases).forEach(function(c){if(x.cases[c]===n.id)x.cases[c]='';});});
  sel=null;save();render();});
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
ta.addEventListener('change',function(){g=parse();render();});
var form=document.getElementById('workflow-form');if(form)form.addEventListener('submit',function(){save();});
buildPalette();g=parse();if(g.nodes.length&&!sel)sel='__t';render();
})();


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


/* Mobile App page: share + folder presets (v1.9.4) */
document.addEventListener('click',function(e){
 var sh=e.target.closest('[data-share-url]');
 if(sh){var d={title:sh.getAttribute('data-share-title')||'',text:sh.getAttribute('data-share-text')||'',url:sh.getAttribute('data-share-url')};
  if(navigator.share){navigator.share(d).catch(function(){});}
  else if(navigator.clipboard){navigator.clipboard.writeText(d.text||d.url).then(function(){var o=sh.textContent;sh.textContent='Copied';setTimeout(function(){sh.textContent=o;},1500);});}
  return;}
 var ch=e.target.closest('[data-path-set]');
 if(ch){var i=document.getElementById('app-path');if(i){i.value=ch.getAttribute('data-path-set');i.focus();}
  document.querySelectorAll('[data-path-set]').forEach(function(c){c.classList.toggle('active',c===ch);});}
});
