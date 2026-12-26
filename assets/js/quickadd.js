/* "+ Add new" as the last choice of the Source, Stage, Lost reason and Pipeline dropdowns. */
(function(){
  var cfg=window.MYCRM_ADD; if(!cfg||typeof HTMLDialogElement!=='function') return;
  var ADD='__add__';
  var names={source:'source',rejection_reason:'reason',stage:'stage',entry:'stage',goal:'stage',move_to:'',pipeline:'pipeline',pipeline_id:'pipeline'};
  var titles={source:'source',reason:'lost reason',stage:'stage',pipeline:'pipeline'};
  function kindOf(sel){
    if(sel.getAttribute('data-add')) return sel.getAttribute('data-add');
    if(sel.id==='stage-reason') return 'reason';
    var f=sel.form;
    if(f&&f.method==='get') return ''; // filters only pick from what exists
    return names[sel.name]||'';
  }
  function decorate(root){
    root.querySelectorAll('select').forEach(function(sel){
      var kind=kindOf(sel);
      if(!kind||cfg.kinds.indexOf(kind)===-1||sel.querySelector('option[value="'+ADD+'"]')) return;
      var o=new Option('\uFF0B Add new '+titles[kind]+'\u2026',ADD);
      sel.add(o);
      sel.dataset.addKind=kind;
      sel.dataset.last=sel.value===ADD?'':sel.value;
    });
  }
  var dialog=document.createElement('dialog');
  dialog.className='stage-dialog confirm-dialog quickadd-dialog'; // confirm-dialog: short bottom sheet on phones
  dialog.innerHTML='<form method="dialog"><h2></h2><label class="qa-pipe">Pipeline<select></select></label>'
    +'<label>Name<input maxlength="40" required autocomplete="off"></label><p class="field-error" role="alert" hidden></p>'
    +'<div class="form-actions"><button class="btn" value="save">\uFF0B Add</button><button class="btn btn-ghost" value="cancel" formnovalidate type="button">Cancel</button></div></form>';
  document.body.appendChild(dialog);
  var form=dialog.querySelector('form'),input=dialog.querySelector('input'),pipe=dialog.querySelector('.qa-pipe'),
      pipeSel=pipe.querySelector('select'),err=dialog.querySelector('.field-error'),target=null;
  Object.keys(cfg.pipelines).forEach(function(id){pipeSel.add(new Option(cfg.pipelines[id],id));});
  dialog.querySelector('[value="cancel"]').addEventListener('click',function(){dialog.close();});
  document.addEventListener('change',function(e){
    var sel=e.target;
    if(!sel.matches||!sel.matches('select[data-add-kind]')) return;
    if(sel.value!==ADD){sel.dataset.last=sel.value;return;}
    e.stopImmediatePropagation();
    var kind=sel.dataset.addKind;
    target=sel; sel.value=sel.dataset.last;
    dialog.querySelector('h2').textContent='Add new '+titles[kind];
    pipe.hidden=kind!=='stage'||Object.keys(cfg.pipelines).length<2;
    var current=cfg.stagePipeline[sel.dataset.last]; if(current) pipeSel.value=current;
    input.value=''; err.hidden=true;
    // Opened from inside another modal dialog: the newest modal sits on top.
    dialog.showModal(); input.focus();
  },true);
  form.addEventListener('submit',function(e){
    e.preventDefault();
    if(!target) return;
    var kind=target.dataset.addKind,button=form.querySelector('[value="save"]');
    button.disabled=true;
    fetch(cfg.url,{method:'POST',credentials:'same-origin',headers:{'Content-Type':'application/x-www-form-urlencoded'},
      body:new URLSearchParams({action:'mycrms_quickadd',_wpnonce:cfg.nonce,kind:kind,label:input.value,pipeline:pipeSel.value}).toString()})
      .then(function(r){return r.json();})
      .then(function(res){
        if(!res.success) throw new Error((res.data&&res.data.message)||'Could not add it.');
        var key=res.data.key,label=res.data.label;
        document.querySelectorAll('select[data-add-kind="'+kind+'"]').forEach(function(sel){
          if(sel.querySelector('option[value="'+key+'"]')) return;
          // In a dropdown grouped by pipeline, a new stage goes into its pipeline's group.
          var group=kind==='stage'&&Array.prototype.filter.call(sel.querySelectorAll('optgroup'),function(g){return g.label===cfg.pipelines[pipeSel.value];})[0];
          if(group) group.appendChild(new Option(label,key));
          else sel.add(new Option(label,key),sel.querySelector('option[value="'+ADD+'"]'));
        });
        if(kind==='stage') cfg.stagePipeline[key]=pipeSel.value;
        if(kind==='pipeline'){cfg.pipelines[key]=label;pipeSel.add(new Option(label,key));}
        target.value=key; target.dataset.last=key;
        dialog.close();
        target.dispatchEvent(new Event('change',{bubbles:true}));
      })
      .catch(function(x){err.textContent=x.message;err.hidden=false;})
      .then(function(){button.disabled=false;});
  });
  decorate(document);
  // Rows and panels built later by other scripts get the choice too.
  new MutationObserver(function(){decorate(document);}).observe(document.body,{childList:true,subtree:true});
})();
