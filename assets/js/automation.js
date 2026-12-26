/* Automations: plain-English node summaries, step checks, save/publish state and unsaved-changes guard.
   Loaded before crm.js, which calls window.mycrmFlow from the canvas. */
(function(){
'use strict';
function words(t){return String(t==null?'':t).replace(/_/g,' ');}
function list(v){return Array.isArray(v)?v.join(', '):String(v==null?'':v);}
var OPS={equals:'is',not_equals:'is not','in':'is one of',not_in:'is not one of',gt:'is over',gte:'is at least',lt:'is under',lte:'is at most',contains:'contains'};
function delay(c){return [['days','day'],['hours','hour'],['minutes','minute']].filter(function(u){return +c[u[0]];}).map(function(u){return c[u[0]]+' '+u[1]+(+c[u[0]]===1?'':'s');}).join(' ');}
function summary(n,stages){
 var c=n.config||{},biz=c.business_hours?', 9am-8pm only':'';
 switch(n.type){
  case 'wait_delay':return delay(c)?'Wait '+delay(c)+biz:(c.business_hours?'Wait for business hours':'Set how long to wait');
  case 'wait_until':var h=+c.offset_hours||0;return (h?Math.abs(h)+'h '+(h<0?'before ':'after '):'At ')+words(c.field||'site_visit_at')+biz;
  case 'wait_event':return 'Until '+words(c.event||'an event')+', max '+(c.timeout_hours||24)+'h';
  case 'if_else':return 'If '+words(c.field||'stage')+' '+(OPS[c.operator]||'is')+' '+(words(list(c.value))||'?');
  case 'switch':return 'Split by '+words(c.field||'source');
  case 'assign':return c.user_id?'Give to user #'+c.user_id:'Give to '+(c.mode==='least_loaded'?'least busy person':'next person in turn');
  case 'change_stage':return c.stage?'Move to '+(stages[c.stage]||c.stage):'Choose a stage';
  case 'add_tag':return c.tag?'Tag #'+c.tag:'Choose a tag';
  case 'remove_tag':return c.tag?'Remove #'+c.tag:'Choose a tag';
  case 'update_field':return c.field?'Set '+words(c.field)+' to '+(c.value===undefined||c.value===''?'?':c.value):'Choose a field';
  case 'create_followup':return 'Task: '+(c.title||'Follow-up')+(+c.days?' in '+c.days+'d':' today');
  case 'send_email':return 'Email: '+(c.subject||'Update from our team');
  case 'send_whatsapp_template':return 'WhatsApp the lead';
  case 'notify':return 'Alert '+(c.target==='managers'?'managers':'lead owner')+(c.title?': '+c.title:'');
  case 'add_note':return 'Note: '+(c.body||'empty');
  case 'enroll_workflow':return 'Start workflow #'+(c.workflow_id||'?');
  case 'remove_workflow':return 'Stop workflow #'+(c.workflow_id||'?');
  case 'webhook':return c.url?'Send to '+c.url:'Set a webhook URL';
  case 'goal':return 'Goal reached';
  case 'end':return 'Workflow ends';
 }
 return n.id;
}
/* Problems with one step that the basic connection checks in crm.js do not cover. */
function check(n){
 var c=n.config||{},out=[];
 if(n.type==='update_field'&&(!c.field||c.value===undefined||c.value===''))out.push('choose a field and a value.');
 if((n.type==='add_tag'||n.type==='remove_tag')&&!c.tag)out.push('choose a tag.');
 return out;
}
window.mycrmFlow={summary:summary,check:check};

/* Phones: step settings open as a bottom sheet, and the first view is centred on the trigger.
   crm.js rebuilds the canvas and inspector, so this works from delegated events. */
(function(){
 var phone=window.matchMedia('(max-width:768px)'),backdrop=null,fitted=false;
 function panel(){return document.querySelector('.flow-inspector');}
 function close(){
  var p=panel();if(p)p.classList.remove('sheet-on');
  if(backdrop)backdrop.classList.remove('on');document.body.classList.remove('wf-sheet-open');
 }
 function head(p){
  if(p.querySelector('.wf-sheet-head'))return;
  var h=document.createElement('div'),t=document.createElement('span'),b=document.createElement('button');
  h.className='wf-sheet-head';t.textContent='Step settings';b.type='button';b.className='btn btn-small';b.textContent='Done';
  b.addEventListener('click',close);h.appendChild(t);h.appendChild(b);p.insertBefore(h,p.firstChild);
 }
 function open(){
  var p=panel();if(!p)return;
  if(!backdrop){backdrop=document.createElement('div');backdrop.className='wf-sheet-backdrop';backdrop.addEventListener('click',close);p.parentNode.insertBefore(backdrop,p);
   new MutationObserver(function(){
    /* A deleted step leaves only a hint in the inspector: close the sheet. */
    if(p.classList.contains('sheet-on')&&!p.querySelector('h3'))close();else head(p);
   }).observe(p,{childList:true});}
  head(p);p.classList.add('sheet-on');backdrop.classList.add('on');document.body.classList.add('wf-sheet-open');p.scrollTop=0;
 }
 /* A step tap, or a tap on an entry in the issue list, selects a step: show its settings. */
 document.addEventListener('click',function(e){
  var t=e.target;if(!phone.matches||!t.closest||t.closest('.fn-tools'))return;
  if(t.closest('.flow-node')||t.closest('.flow-status li button'))setTimeout(open,0);
 },true);
 document.addEventListener('keydown',function(e){if(e.key==='Escape')close();});
 phone.addEventListener&&phone.addEventListener('change',close);
 document.addEventListener('mycrm:flow',function(){
  if(fitted||!phone.matches)return;fitted=true;
  setTimeout(function(){
   var out=document.querySelector('.flow-zoom [aria-label="Zoom out"]');if(out){out.click();out.click();}
   var cv=document.getElementById('flow-canvas'),t=cv&&cv.querySelector('.flow-trigger');
   if(t)cv.scrollLeft+=t.getBoundingClientRect().left+t.getBoundingClientRect().width/2-cv.getBoundingClientRect().left-cv.clientWidth/2;
  },0);
 });
})();

var form=document.getElementById('workflow-form');
if(!form)return;
var saved=form.getAttribute('data-saved')==='1',status=form.getAttribute('data-status'),
 forced=form.getAttribute('data-unsaved')==='1',issues=0,base=null,leaving=false;
function q(s){return form.querySelector(s);}
/* Canvas positions are cosmetic but still part of what Save stores. */
function snapshot(){
 var raw=q('#graph-json').value,g=raw;try{g=JSON.stringify(JSON.parse(raw));}catch(e){}
 return JSON.stringify([q('[name=name]').value,q('[name=description]').value,g]);
}
function dirty(){return forced||(base!==null&&snapshot()!==base);}
function set(value,off,why){
 var b=q('button[value="'+value+'"]');if(!b)return;b.disabled=off;b.title=off?why:'';
}
function refresh(){
 var named=q('[name=name]').value.trim()!=='',d=dirty();
 set('publish',!saved||d||issues>0||!named,issues>0||!named?'Fix the listed issues first.':'Save the draft first.');
 set('pause',!saved||d||status!=='published',!saved||d?'Save the draft first.':'Only a published workflow can be paused.');
 var hint=document.getElementById('wf-dirty');
 if(hint)hint.textContent=d?'Unsaved changes':(saved?'All changes saved':'Not saved yet');
}
document.addEventListener('mycrm:flow',function(e){
 issues=e.detail.issues;
 if(base===null)base=snapshot();
 refresh();
});
var actions=q('.form-actions.sticky-save');
if(actions){var hint=document.createElement('span');hint.id='wf-dirty';hint.className='wf-dirty';hint.setAttribute('role','status');actions.appendChild(hint);}
form.addEventListener('input',refresh);
form.addEventListener('change',refresh);
/* The inspector and canvas sit outside the form; look again after any interaction. */
['change','click','pointerup'].forEach(function(t){document.addEventListener(t,function(){setTimeout(refresh,0);});});
form.addEventListener('submit',function(){leaving=true;});
window.addEventListener('beforeunload',function(e){
 if(!leaving&&dirty()){e.preventDefault();e.returnValue='';}
});
})();
