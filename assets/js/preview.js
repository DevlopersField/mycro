/* Visual previews for WhatsApp messages, emails and workflow templates.
   All user text goes in through textContent. No delivery ticks: a preview is never a sent message. */
(function(){
'use strict';
var C=window.MYCRM_PV;
if(!C)return;

function el(tag,cls,text){var e=document.createElement(tag);if(cls)e.className=cls;if(text!==undefined)e.textContent=text;return e;}
function words(t){return String(t==null?'':t).replace(/_/g,' ');}
function fill(text,map){return String(text==null?'':text).replace(/\{[a-z_]+\}/g,function(k){return Object.prototype.hasOwnProperty.call(map,k)?map[k]:k;});}

/* Sample values from inc/messages.php: the same codes work in every message. */
var SAMPLE=C.samples||{};

/* WhatsApp formatting: *bold*, _italic_, ~strike~. A mark counts only when it hugs the text. */
var MARK=/(^|[^A-Za-z0-9])([*_~])(?=\S)([^\n]*?\S)\2(?![A-Za-z0-9])/;
var TAGS={'*':'strong','_':'em','~':'s'};
function format(parent,text){
  var m=MARK.exec(text);
  if(!m){parent.appendChild(document.createTextNode(text));return;}
  var start=m.index+m[1].length,node=el(TAGS[m[2]]);
  parent.appendChild(document.createTextNode(text.slice(0,start)));
  format(node,m[3]);parent.appendChild(node);
  format(parent,text.slice(m.index+m[0].length));
}

function now(){return new Date().toLocaleTimeString([],{hour:'2-digit',minute:'2-digit'});}

/* Phone chat mock. Returns {node, set(text)}. */
function phone(caption){
  var box=el('figure','pv-phone'),head=el('div','pv-head'),chat=el('div','pv-chat'),bubble=el('div','pv-bubble'),body=el('div','pv-text');
  head.appendChild(el('span','pv-avatar',(C.business||'M').charAt(0).toUpperCase()));
  head.appendChild(el('strong','pv-name',C.business));
  bubble.appendChild(body);bubble.appendChild(el('span','pv-time',now()));
  chat.appendChild(bubble);box.appendChild(head);box.appendChild(chat);
  box.appendChild(el('figcaption','pv-cap',caption||'Preview only. Nothing has been sent.'));
  return {node:box,set:function(text){
    body.textContent='';
    if(String(text).trim()){body.classList.remove('pv-empty');format(body,String(text).replace(/\r\n?/g,'\n'));}
    else{body.classList.add('pv-empty');body.textContent='Empty message';}
  }};
}
function sampleBubble(text){var p=phone('Sample values. Nothing has been sent.');p.set(fill(text,SAMPLE));return p;}

/* Cloud API templates live in Meta, so only the name and language are known here. */
function apiCard(){
  var box=el('div','pv-api'),title=el('strong'),note=el('span','pv-cap','The wording is stored and approved in Meta, so it cannot be previewed here.');
  box.appendChild(title);box.appendChild(note);
  return {node:box,set:function(name,lang){title.textContent='Meta template: '+(name||'(no name)')+' · '+(lang||'en_US');}};
}

/* plain: an email to the team, without logo and unsubscribe link. */
function emailCard(plain){
  var box=el('figure','pv-mail'),meta=el('dl','pv-mail-meta'),from=el('dd'),subject=el('dd','pv-mail-subject'),body=el('div','pv-mail-body');
  meta.appendChild(el('dt','','From'));meta.appendChild(from);meta.appendChild(el('dt','','Subject'));meta.appendChild(subject);
  from.textContent=C.fromName+' <'+C.fromEmail+'>';
  box.appendChild(meta);
  if(C.logo&&!plain){var img=el('img','pv-mail-logo');img.src=C.logo;img.alt='Company logo';box.appendChild(img);}
  box.appendChild(body);
  if(!plain)box.appendChild(el('div','pv-mail-foot','Unsubscribe link is added here.'));
  box.appendChild(el('figcaption','pv-cap','Sample values. Emails go as plain text'+(C.logo&&!plain?', so the logo arrives as a link':'')+'. Nothing has been sent.'));
  return {node:box,set:function(s,b){
    subject.textContent=fill(s||'Update from our team',SAMPLE);
    body.textContent=fill(b,SAMPLE);
  }};
}

/* Message preview for one automation step, or null when the step sends nothing to the lead. */
function stepPreview(type,config){
  if(type==='send_email'){var m=emailCard();m.set(config.subject,config.body);return m.node;}
  if(type==='send_whatsapp_template'){
    /* A funnel step has its own wording and is always queued, in either mode. */
    if(config.message){var w=phone('Sample values. Nothing has been sent.');w.set(fill(config.message,SAMPLE));return w.node;}
    if(C.api){var a=apiCard();a.set(C.templateName,C.templateLanguage);return a.node;}
    var t=C.templates[config.wa_template]||C.templates.follow_up;
    return sampleBubble(t.text).node;
  }
  return null;
}

/* Messages screen: every text box has its preview, updated while typing. */
document.querySelectorAll('.msg-area').forEach(function(box){
  var area=box.querySelector('textarea'),to=box.querySelector('.msg-preview'),kind=box.dataset.msg,mail=box.closest('.msg-mail'),map=Object.assign({},SAMPLE),view,subject=null;
  if(mail){Object.assign(map,JSON.parse(mail.dataset.sample||'{}'));subject=mail.querySelector('input');}
  if(kind==='mail'){view=emailCard(true);}
  else if(kind==='bell'){var b=el('div','pv-bell'),t=el('strong'),x=el('span');b.appendChild(t);b.appendChild(x);view={node:b,set:function(s,m){t.textContent=s;x.textContent=m;}};}
  else{var p=phone('Example values. Nothing has been sent.');view={node:p.node,set:function(s,m){p.set(m);}};}
  function update(){view.set(fill(subject?subject.value:'',map),fill(area.value,map));}
  to.appendChild(view.node);area.addEventListener('input',update);if(subject)subject.addEventListener('input',update);update();
});
(function(){
  var name=document.querySelector('input[name="whatsapp_template_name"]'),lang=document.querySelector('input[name="whatsapp_template_language"]');
  if(!name)return;
  var card=apiCard();
  function update(){card.set(name.value,lang?lang.value:'');}
  name.parentNode.appendChild(card.node);name.addEventListener('input',update);if(lang)lang.addEventListener('input',update);
  update();
})();

/* Lead page: the lead's own values, one button per template. */
document.querySelectorAll('[data-pv-lead]').forEach(function(host){
  var list;try{list=JSON.parse(host.getAttribute('data-pv-lead'));}catch(e){return;}
  if(!list.length)return;
  var tabs=el('div','pv-tabs'),p=phone('Preview for this lead. Nothing is sent until you send it in WhatsApp.');
  function show(i){p.set(list[i].text);Array.prototype.forEach.call(tabs.children,function(b,n){b.classList.toggle('active',n===i);b.setAttribute('aria-pressed',n===i?'true':'false');});}
  list.forEach(function(t,i){var b=el('button','pv-tab',t.label);b.type='button';b.addEventListener('click',function(){show(i);});tabs.appendChild(b);});
  host.appendChild(tabs);host.appendChild(p.node);show(0);
});
document.querySelectorAll('form input[name="action"][value="mycrms_whatsapp_api_send"]').forEach(function(input){
  var card=apiCard(),form=input.parentNode;card.set(C.templateName,C.templateLanguage);
  form.insertBefore(card.node,form.querySelector('label'));
});

/* WhatsApp Queue: the server's text for that lead, drawn as a bubble. */
document.querySelectorAll('[data-pv-text]').forEach(function(source){
  var p=phone('Preview of the prefilled message.');p.set(source.getAttribute('data-pv-text'));
  source.parentNode.insertBefore(p.node,source);source.hidden=true;
});

/* Template gallery: step flow on each card, messages when expanded. */
var ICONS={trigger:'⚡',wait_delay:'⏱',wait_until:'📅',wait_event:'⏳',if_else:'⑂',switch:'🔀',assign:'👤',change_stage:'🔁',add_tag:'🏷',remove_tag:'🏷',update_field:'✏️',create_followup:'✅',send_email:'✉️',send_whatsapp_template:'💬',notify:'🔔',add_note:'📝',enroll_workflow:'➕',remove_workflow:'➖',webhook:'🌐',end:'🏁'};
var LABELS={wait_delay:'Wait',wait_until:'Wait',wait_event:'Wait',if_else:'Check',switch:'Branch',assign:'Assign',change_stage:'Stage',add_tag:'Tag',remove_tag:'Untag',update_field:'Update',create_followup:'Task',send_email:'Email',send_whatsapp_template:'WhatsApp',notify:'Alert',add_note:'Note',enroll_workflow:'Enroll',remove_workflow:'Remove',webhook:'Webhook'};
document.querySelectorAll('.wf-template[data-pv-graph]').forEach(function(card){
  var g;try{g=JSON.parse(card.getAttribute('data-pv-graph'));}catch(e){return;}
  var flow=el('ol','pv-flow'),messages=[];
  function step(type,label,title){
    var li=el('li','pv-step pv-'+(type.indexOf('wait')===0?'wait':type)),icon=el('span','pv-icon',ICONS[type]||'▶');
    title=title.replace('followup','follow-up').replace('whatsapp','WhatsApp');
    icon.setAttribute('aria-hidden','true');li.title=title.charAt(0).toUpperCase()+title.slice(1);li.appendChild(icon);li.appendChild(el('small','',label));flow.appendChild(li);
  }
  step('trigger','Start','Trigger: '+words(g.trigger));
  g.steps.forEach(function(s){
    if(s.type==='end'||s.type==='goal')return;
    step(s.type,LABELS[s.type]||words(s.type),words(s.type));
    var view=stepPreview(s.type,s.config||{});if(view)messages.push(view);
  });
  step('end','End','End');
  var form=card.querySelector('form');
  card.insertBefore(flow,form);
  if(messages.length){
    var d=el('details','pv-more');d.appendChild(el('summary','','Preview message'+(messages.length>1?'s ('+messages.length+')':'')));
    messages.forEach(function(m){d.appendChild(m);});
    card.insertBefore(d,form);
  }
});

/* Workflow editor: preview inside the step settings. crm.js rebuilds that panel, so watch it. */
(function(){
  var panel=document.querySelector('.flow-inspector');
  if(!panel)return;
  var current=null;
  function control(label){
    var all=panel.querySelectorAll('label');
    for(var i=0;i<all.length;i++){
      if(all[i].firstChild&&all[i].firstChild.nodeValue===label)return all[i].querySelector('select,textarea,input');
    }
    return null;
  }
  function value(label){var c=control(label);return c?c.value:'';}
  function config(type){
    if(type==='send_email')return {subject:value('Subject'),body:value('Body')};
    var chosen=value('Queue message (Free mode)');
    if(!chosen){
      var trigger='';try{trigger=JSON.parse(document.getElementById('graph-json').value).trigger.type;}catch(e){}
      chosen=trigger==='lead_created'?'welcome':(String(trigger).indexOf('site_visit')===0?'site_visit':'follow_up');
    }
    return {wa_template:chosen,message:value('Message')};
  }
  function draw(){
    var type=value('Step type'),view=type?stepPreview(type,config(type)):null;
    if(current&&current.parentNode)current.parentNode.removeChild(current);
    current=view;
    if(view)panel.insertBefore(view,panel.querySelector('h4'));
  }
  new MutationObserver(function(){if(!current||current.parentNode!==panel)draw();}).observe(panel,{childList:true});
  panel.addEventListener('input',draw);panel.addEventListener('change',function(){if(current&&current.parentNode===panel)draw();});
  draw();
})();
})();
