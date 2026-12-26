/* Team chat: load, send, seen marks, clear. Message text is only ever put in with textContent. */
(function(){
  'use strict';
  var el=document.querySelector('.chat');if(!el)return;
  var peer=+el.getAttribute('data-with');if(!peer)return;
  var log=document.getElementById('chat-log'),form=document.getElementById('chat-form'),input=document.getElementById('chat-text'),error=document.getElementById('chat-error');
  var shown='',have='',quiet=0,timer=null,busy=false,sending=false,live=true,bad=0;
  var refresh=document.getElementById('chat-refresh');

  function post(op,data){
    var body=new URLSearchParams(Object.assign({action:'mycrms_chat',op:op,peer:peer,_wpnonce:el.getAttribute('data-nonce')},data||{}));
    return fetch(el.getAttribute('data-ajax'),{method:'POST',credentials:'same-origin',body:body})
      .then(function(r){return r.json();})
      .then(function(j){if(!j.success)throw new Error(typeof j.data==='string'?j.data:'Something went wrong.');return j.data;});
  }
  function fail(t){error.textContent=t||'';error.hidden=!t;}
  function node(tag,cls,text){var n=document.createElement(tag);if(cls)n.className=cls;if(text!==undefined)n.textContent=text;return n;}
  function day(d){
    var t=new Date(),y=new Date(Date.now()-864e5);
    if(d.toDateString()===t.toDateString())return 'Today';
    if(d.toDateString()===y.toDateString())return 'Yesterday';
    return d.toLocaleDateString([], {day:'numeric',month:'short',year:'numeric'});
  }
  function render(messages){
    var key=JSON.stringify(messages);if(key===shown)return;shown=key;
    var atEnd=log.scrollHeight-log.scrollTop-log.clientHeight<80||!log.childNodes.length,last='';
    log.textContent='';
    if(!messages.length)log.appendChild(node('p','chat-empty muted','No messages yet. Say hello.'));
    messages.forEach(function(m){
      var d=new Date(m.at*1000),today=day(d);
      if(today!==last){last=today;log.appendChild(node('p','chat-day',today));}
      var b=node('div','chat-msg'+(m.mine?' mine':''));
      b.appendChild(node('span','chat-text',m.text));
      var meta=node('small','',d.toLocaleTimeString([], {hour:'numeric',minute:'2-digit'}));
      if(m.mine){
        var tick=node('span','chat-tick'+(m.seen?' seen':''),m.seen?' ✓✓ Seen':' ✓ Sent');
        meta.appendChild(tick);
      }
      b.appendChild(meta);log.appendChild(b);
    });
    if(atEnd)log.scrollTop=log.scrollHeight;
    var row=document.querySelector('.chat-person.active'),end=messages[messages.length-1];
    if(row&&end)row.querySelector('.chat-who small').textContent=end.text.slice(0,40);
  }
  function load(){
    if(busy)return Promise.resolve();busy=true;
    var seen=!document.hidden;
    return post('thread',seen?{seen:1,have:have}:{have:have}).then(function(d){
      bad=0;live=d.live!==false;refresh.hidden=live;
      if(d.same)quiet++;else{quiet=0;have=d.sig;render(d.messages);if(seen)dispatchEvent(new Event('mycrm-chat-read'));}
      fail('');
      document.getElementById('chat-online').textContent=d.online?'Online':'Offline';
      var badge=document.querySelector('.chat-person.active .chat-unread');if(badge&&seen)badge.remove();
    }).catch(function(e){bad++;fail(e.message);}).then(function(){busy=false;});
  }
  /* 3 seconds while talking, slower the longer nothing happens (12 at most), 30 in a background tab.
     With live checks off (Features & Access) it loads once, after sending, on Refresh and on coming back to the tab. */
  function loop(){load().then(function(){clearTimeout(timer);if(live)timer=setTimeout(loop,bad?Math.min(120000,12000*bad):document.hidden?30000:Math.min(12000,3000+quiet*1000));});}
  refresh.addEventListener('click',function(){clearTimeout(timer);loop();});
  input.addEventListener('focus',function(){quiet=0;});
  document.addEventListener('visibilitychange',function(){if(!document.hidden){clearTimeout(timer);loop();}});

  function grow(){input.style.height='auto';input.style.height=Math.min(input.scrollHeight,120)+'px';}
  input.addEventListener('input',grow);
  input.addEventListener('keydown',function(e){
    if(e.key==='Enter'&&!e.shiftKey&&!e.isComposing&&!matchMedia('(pointer:coarse)').matches){e.preventDefault();form.requestSubmit();}
  });
  form.addEventListener('submit',function(e){
    e.preventDefault();e.stopImmediatePropagation();
    var text=input.value.trim();if(!text||sending)return;
    sending=true;fail('');
    post('send',{body:text}).then(function(){
      input.value='';grow();shown='';have='';quiet=0;busy=false;return load().then(function(){log.scrollTop=log.scrollHeight;});
    }).catch(function(e2){fail(e2.message+' Your text is still here.');}).then(function(){sending=false;input.focus();});
  },true);
  document.getElementById('chat-clear').addEventListener('click',function(){
    if(!confirm('Clear this chat for you? The other person keeps their copy.'))return;
    post('clear').then(function(){shown='';have='';busy=false;load();}).catch(function(e){fail(e.message);});
  });
  loop();
})();
