/* Huddle: ringing on every CRM page, and the call window. */
(function(){
  'use strict';
  var C=window.MYCRM_HUDDLE;if(!C)return;
  function $(id){return document.getElementById(id);}
  function post(op,data){
    var body=new URLSearchParams(Object.assign({action:'mycrms_huddle',op:op,_wpnonce:C.nonce},data||{}));
    return fetch(C.ajax,{method:'POST',credentials:'same-origin',body:body,keepalive:op==='end'})
      .then(function(r){return r.json();})
      .then(function(j){if(!j.success)throw new Error(typeof j.data==='string'?j.data:'Something went wrong.');return j.data;});
  }
  function openWindow(query){
    var url=C.url+(C.url.indexOf('?')<0?'?':'&')+query;
    // Tells the call window that a click in the CRM opened it (a link from elsewhere cannot set this).
    try{localStorage.setItem('mycrm_huddle_go',JSON.stringify({q:query,at:Date.now()}));}catch(err){}
    var w=window.open(url,'mycrm-huddle','width=900,height=640');
    if(!w)location.href=url;
  }

  var audio=null;
  document.addEventListener('pointerdown',function(){if(audio&&audio.state==='suspended')audio.resume().catch(function(){});});
  /* Short beeps: [frequency, start, length]. A browser stays silent until the page has been clicked. */
  function tone(notes){
    try{
      audio=audio||new (window.AudioContext||window.webkitAudioContext)();
      if(audio.state==='suspended')audio.resume().catch(function(){});
      notes.forEach(function(n){
        var o=audio.createOscillator(),g=audio.createGain();o.frequency.value=n[0];g.gain.value=.08;
        o.connect(g);g.connect(audio.destination);o.start(audio.currentTime+n[1]);o.stop(audio.currentTime+n[1]+n[2]);
      });
    }catch(err){}
  }

  var root=document.querySelector('.hud');
  if(!root){listen();return;}
  call(root);

  /* ---------- every other CRM page ---------- */
  function listen(){
    document.addEventListener('click',function(e){
      var b=e.target.closest&&e.target.closest('[data-huddle]');
      if(!b||b.classList.contains('busy'))return;
      openWindow('to='+encodeURIComponent(b.getAttribute('data-huddle')));
      // Shows the click was taken, and stops a double click.
      var label=b.querySelector('span');b.classList.add('busy');b.setAttribute('aria-busy','true');if(label)label.textContent='Opening…';
      setTimeout(function(){b.classList.remove('busy');b.removeAttribute('aria-busy');if(label)label.textContent='Huddle';},2500);
    });
    document.addEventListener('input',function(e){
      if(!e.target.classList||!e.target.classList.contains('hud-find'))return;
      var q=e.target.value.toLowerCase();
      Array.prototype.forEach.call(document.querySelectorAll('.hud-person'),function(row){row.hidden=row.querySelector('strong').textContent.toLowerCase().indexOf(q)<0;});
    });
    var box=null,shown=0,ring=null;
    function beep(){tone([[660,0,.18],[880,.2,.18],[660,.45,.18],[880,.65,.18]]);}
    function hide(){if(box)box.remove();box=null;shown=0;clearInterval(ring);}
    /* The caller gave up, or it was answered somewhere else: say so for a moment, then close. */
    function gone(){
      if(!box){shown=0;return;}
      clearInterval(ring);var b=box;box=null;shown=0;
      b.textContent='Huddle call ended';setTimeout(function(){b.remove();},2000);
    }
    function show(id,from){
      if(shown===id)return;hide();shown=id;
      box=document.createElement('div');box.className='hud-ring';box.setAttribute('role','alertdialog');box.setAttribute('aria-label','Incoming huddle');
      var text=document.createElement('p'),name=document.createElement('strong');name.textContent=from;
      text.appendChild(name);text.appendChild(document.createTextNode(' invites you to a huddle'));box.appendChild(text);
      [['Join','btn',function(){openWindow('join='+id);hide();shown=id;settled();}],
       ['Decline','btn btn-ghost',function(){post('decline',{id:id}).catch(function(){});hide();shown=id;settled();}]].forEach(function(d){
        var b=document.createElement('button');b.type='button';b.className=d[1];b.textContent=d[0];b.addEventListener('click',d[2]);box.appendChild(b);
      });
      document.body.appendChild(box);
      // Several open tabs: only the one in view (or the one that asks the server) makes the sound.
      var sound=function(){if(!document.hidden||leader())beep();};sound();ring=setInterval(sound,2500);
      if(document.hidden&&window.Notification&&Notification.permission==='granted'){try{new Notification(from+' invites you to a huddle',{tag:'mycrm-huddle'});}catch(err){}}
    }
    /* New chat messages: the number on the top icon, and a browser notice when the CRM is in the background. */
    var told=null;
    function chat(c){
      if(!c)return;
      var icon=document.getElementById('crm-chat');
      if(icon){
        var badge=icon.querySelector('.badge');
        if(!c.count){if(badge)badge.remove();}
        else{if(!badge){badge=document.createElement('span');badge.className='badge';icon.appendChild(badge);}badge.textContent=c.count;}
      }
      if(told!==null&&c.id>told&&document.hidden&&window.Notification&&Notification.permission==='granted'){try{new Notification('Message from '+c.from,{body:c.text,tag:'mycrm-chat'});}catch(err){}}
      told=Math.max(told||0,c.id);
    }
    /* Server load: only one tab of this browser asks, the others read its answer. It asks less often when
       nobody is looking, and backs right off when the server has trouble. */
    var me=String(Math.random()),fails=0,used=Date.now(),timer=null;
    var LEAD='mycrm_poll_'+C.user,DATA='mycrm_poll_data_'+C.user; // another account on this browser has its own
    ['pointerdown','keydown','scroll'].forEach(function(n){addEventListener(n,function(){used=Date.now();},{passive:true,capture:true});});
    function read(k){try{return JSON.parse(localStorage.getItem(k));}catch(e){return null;}}
    function write(k,v){try{localStorage.setItem(k,JSON.stringify(v));}catch(e){}}
    function wait(){
      if(box)return 2000;
      var every=document.hidden||Date.now()-used>300000?30000:15000;
      return Math.min(120000,every*Math.pow(2,fails));
    }
    function leader(){
      var l=read(LEAD);
      return !l||l.id===me||Date.now()-l.at>l.every*2+2000||(!document.hidden&&l.hidden);
    }
    function apply(d){if(d.mode)C.live=d.mode==='live';chat(d.chat);if(d.id)show(d.id,d.from);else gone();}
    // Live checks off (Features & Access): ask again only while a call is ringing on this page.
    function next(ms){clearTimeout(timer);if(C.live||box)timer=setTimeout(poll,ms);}
    /* Answered here: the other tabs stop ringing at once. */
    function settled(){write(DATA,{at:Date.now(),d:{id:0}});}
    function poll(){
      if(!leader()){next(wait());return;}
      write(LEAD,{id:me,at:Date.now(),every:wait(),hidden:document.hidden});
      post('incoming').then(function(d){fails=0;apply(d);write(DATA,{at:Date.now(),d:d});})
        .catch(function(){fails=Math.min(fails+1,4);})
        .then(function(){write(LEAD,{id:me,at:Date.now(),every:wait(),hidden:document.hidden});next(wait());});
    }
    addEventListener('storage',function(e){if(e.key===DATA){var v=read(e.key);if(v&&v.d)apply(v.d);}});
    document.addEventListener('visibilitychange',function(){if(!document.hidden){used=Date.now();next(500);}});
    addEventListener('pagehide',function(){var l=read(LEAD);if(l&&l.id===me){try{localStorage.removeItem(LEAD);}catch(e){}}});
    addEventListener('mycrm-chat-read',function(){clearTimeout(timer);timer=setTimeout(poll,300);});
    if(!C.live){if(C.now)apply(C.now);if(box)next(2000);return;}
    // Moving between pages does not ask again: the page already has a fresh unread number.
    var last=read(DATA),age=last?Date.now()-last.at:1e9;
    if(last&&last.d&&age>=0&&age<15000){if(last.d.id)show(last.d.id,last.d.from);next(box?1000:15000-age);}else poll();
  }

  /* ---------- the call window ---------- */
  function call(el){
    var to=+el.getAttribute('data-to')||0,join=+el.getAttribute('data-join')||0;
    var id=join,pc=null,dc=null,sending=[],mic=null,cam=null,screen=null,timer=null,over=false,started=0;
    var theirs={cam:false,screen:false},remote={},starting=null,asking={},drawing=false,color='#e11d48',strokes=[];
    var ink=$('hud-ink'),view=$('hud-screen'),stage=$('hud-stage');

    function status(t){$('hud-status').textContent=t;}
    function peer(name){if(name){$('hud-peer').textContent=name;$('hud-idle').textContent=name.charAt(0).toUpperCase();}}
    peer(el.getAttribute('data-peer'));

    var ringback=null;
    function quiet(){clearInterval(ringback);ringback=null;}
    function close(){
      if(/MyCRMApp\//.test(navigator.userAgent)){location.href='mycrmapp://close';}
      else window.close();
      setTimeout(function(){location.replace(C.url);},600); // a window the browser will not close
    }
    /* stay: keep the window open so a problem can be read. */
    function finish(message,stay){
      if(over)return;over=true;clearInterval(timer);quiet();
      if(!stay){tone([[480,0,.2],[360,.25,.3]]);setTimeout(close,2500);}
      [mic,cam,screen].forEach(function(s){if(s)s.getTracks().forEach(function(t){t.stop();});});
      if(pc)pc.close();
      status(message||'Huddle ended');
      ['hud-mic','hud-cam','hud-share','hud-draw'].forEach(function(b){$(b).disabled=true;});
      view.hidden=ink.hidden=$('hud-me').hidden=$('hud-them').hidden=$('hud-pens').hidden=true;
      $('hud-leave').querySelector('span').textContent='Close';
    }
    function leave(){
      if(over){close();return;}
      send({t:'bye'});
      var done=id?post('end',{id:id}):(starting||Promise.resolve()); // a call still being placed ends once it has an id
      finish('You left the huddle',true);
      done.catch(function(){}).then(close);
    }
    $('hud-leave').addEventListener('click',leave);
    addEventListener('pagehide',function(){if(!over&&id){send({t:'bye'});post('end',{id:id}).catch(function(){});}});

    function send(m){if(dc&&dc.readyState==='open')dc.send(JSON.stringify(m));}
    function tellState(){send({t:'state',cam:!!cam,screen:!!screen});}
    function num(n){return typeof n==='number'&&n>=0&&n<=1;}
    function receive(e){
      var m;try{m=JSON.parse(e.data);}catch(err){return;}
      if(m.t==='bye'){finish('The other person left');}
      else if(m.t==='state'){
        theirs.cam=!!m.cam;
        if(!!m.screen!==theirs.screen){theirs.screen=!!m.screen;strokes=[];if(theirs.screen&&screen)stopShare();}
        paint();
      }
      else if(m.t==='clear'){strokes=[];redraw();}
      else if(m.t==='line'&&/^#[0-9a-f]{6}$/.test(m.c)&&Array.isArray(m.p)&&m.p.every(num)&&m.p.length===4){addLine(m.c,m.p);}
    }
    function channel(c){dc=c;dc.onmessage=receive;dc.onopen=function(){tellState();};}

    /* Videos and the pencil layer follow what each side has switched on. */
    function video(node,stream,on){
      node.hidden=!on;
      if(on){if(node.srcObject!==stream)node.srcObject=stream;var p=node.play();if(p)p.catch(function(){});}
    }
    function paint(){
      var shown=screen||(theirs.screen?remote.screen:null);
      video(view,shown,!!shown);ink.hidden=!shown;
      video($('hud-me'),cam,!!cam);
      video($('hud-them'),remote.cam,theirs.cam&&!!remote.cam);
      el.classList.toggle('sharing',!!shown);
      $('hud-draw').disabled=!shown;
      if(!shown){drawing=false;strokes=[];}
      press('hud-draw',drawing);$('hud-pens').hidden=!drawing;ink.classList.toggle('pen',drawing);
      press('hud-cam',!!cam);press('hud-share',!!screen);
      redraw();
    }
    function press(b,on){$(b).setAttribute('aria-pressed',on?'true':'false');}

    /* Where the shared picture really is inside the video box (it keeps its shape). */
    function box(){
      var w=stage.clientWidth,h=stage.clientHeight,vw=view.videoWidth||w,vh=view.videoHeight||h;
      var k=Math.min(w/vw,h/vh),bw=vw*k,bh=vh*k;
      return {x:(w-bw)/2,y:(h-bh)/2,w:bw,h:bh};
    }
    function redraw(){
      if(ink.hidden)return;
      var b=box();ink.style.left=b.x+'px';ink.style.top=b.y+'px';ink.style.width=b.w+'px';ink.style.height=b.h+'px';
      ink.width=Math.round(b.w);ink.height=Math.round(b.h);
      strokes.forEach(line);
    }
    function line(s){
      var g=ink.getContext('2d'),p=s.p;g.strokeStyle=s.c;g.lineWidth=4;g.lineCap='round';
      g.beginPath();g.moveTo(p[0]*ink.width,p[1]*ink.height);g.lineTo(p[2]*ink.width+.01,p[3]*ink.height);g.stroke();
    }
    function addLine(c,p){if(strokes.length>6000)strokes.shift();var s={c:c,p:p};strokes.push(s);line(s);}
    var from=null;
    function at(e){var r=ink.getBoundingClientRect();return [Math.min(1,Math.max(0,(e.clientX-r.left)/r.width)),Math.min(1,Math.max(0,(e.clientY-r.top)/r.height))];}
    ink.addEventListener('pointerdown',function(e){if(!drawing)return;e.preventDefault();ink.setPointerCapture(e.pointerId);from=at(e);move(e);});
    function move(e){
      if(!drawing||!from)return;var to2=at(e),p=from.concat(to2);from=to2;addLine(color,p);send({t:'line',c:color,p:p});
    }
    ink.addEventListener('pointermove',move);
    ['pointerup','pointercancel'].forEach(function(n){ink.addEventListener(n,function(){from=null;});});
    view.addEventListener('resize',redraw);view.addEventListener('loadedmetadata',redraw);addEventListener('resize',redraw);
    $('hud-draw').addEventListener('click',function(){drawing=!drawing;paint();});
    $('hud-clear').addEventListener('click',function(){strokes=[];redraw();send({t:'clear'});});
    Array.prototype.forEach.call(document.querySelectorAll('.hud-color'),function(b){
      b.setAttribute('aria-pressed',b.getAttribute('data-color')===color?'true':'false');
      b.addEventListener('click',function(){
        color=b.getAttribute('data-color');
        Array.prototype.forEach.call(document.querySelectorAll('.hud-color'),function(o){o.setAttribute('aria-pressed',o===b?'true':'false');});
      });
    });
    $('hud-draw').disabled=true;

    $('hud-mic').addEventListener('click',function(){
      if(!mic){status('No microphone. Allow it in the browser and start again.');return;}
      var t=mic.getAudioTracks()[0];t.enabled=!t.enabled;press('hud-mic',!t.enabled);
      $('hud-mic').querySelector('span').textContent=t.enabled?'Mute':'Unmute';
    });
    $('hud-cam').addEventListener('click',function(){
      if(over||!sending[2]||asking.cam)return;
      if(cam){cam.getTracks().forEach(function(t){t.stop();});cam=null;sending[1].replaceTrack(null);tellState();paint();return;}
      asking.cam=true;
      navigator.mediaDevices.getUserMedia({video:{width:640,height:480}}).then(function(s){
        asking.cam=false;
        if(over){s.getTracks().forEach(function(t){t.stop();});return;} // the call ended while the browser was asking
        cam=s;sending[1].replaceTrack(s.getVideoTracks()[0]);tellState();paint();
      }).catch(function(){asking.cam=false;status('Camera not available');});
    });
    function stopShare(){
      if(!screen)return;screen.getTracks().forEach(function(t){t.stop();});screen=null;strokes=[];
      sending[2].replaceTrack(null);tellState();paint();
    }
    if(!navigator.mediaDevices||!navigator.mediaDevices.getDisplayMedia)$('hud-share').hidden=true; // phones
    $('hud-share').addEventListener('click',function(){
      if(over||!sending[2]||asking.screen)return;
      if(screen){stopShare();return;}
      asking.screen=true;
      navigator.mediaDevices.getDisplayMedia({video:true}).then(function(s){
        asking.screen=false;
        if(over){s.getTracks().forEach(function(t){t.stop();});return;}
        screen=s;strokes=[];var t=s.getVideoTracks()[0];t.onended=stopShare;
        sending[2].replaceTrack(t);tellState();paint();
      }).catch(function(){asking.screen=false;});
    });

    /* One offer and one answer, each sent after the addresses are collected. Audio, camera and screen
       have their slots from the start, so switching them on later needs nothing from the server. */
    function gathered(){
      return new Promise(function(done){
        if(pc.iceGatheringState==='complete')return done();
        var t=setTimeout(done,3000);
        pc.addEventListener('icegatheringstatechange',function(){if(pc.iceGatheringState==='complete'){clearTimeout(t);done();}});
      });
    }
    function connect(){
      pc=new RTCPeerConnection({iceServers:C.ice});
      pc.ontrack=function(e){
        var i=pc.getTransceivers().indexOf(e.transceiver),s=new MediaStream([e.track]);
        if(i===0){$('hud-audio').srcObject=s;var p=$('hud-audio').play();if(p)p.catch(function(){status('Click anywhere to hear');document.addEventListener('click',function(){$('hud-audio').play();},{once:true});});}
        else if(i===1)remote.cam=s;else remote.screen=s;
        paint();
      };
      pc.onconnectionstatechange=function(){
        if(over)return;
        if(pc.connectionState==='connected'){started=started||Date.now();status('Connected');tellState();}
        else if(pc.connectionState==='disconnected')status('Reconnecting…');
        else if(pc.connectionState==='failed'){if(id)post('end',{id:id}).catch(function(){});finish('Could not connect. One network may need a relay (TURN) server.',true);}
      };
    }
    function watch(){
      if(over)return;
      var answered=!!join;
      var tick=0;
      timer=setInterval(function(){
        // Connected: the two browsers talk directly, so a sign of life every 6 seconds is enough.
        if(pc&&pc.connectionState==='connected'&&++tick%3)return;
        post('state',{id:id}).then(function(d){
          if(d.status==='declined')finish(($('hud-peer').textContent||'They')+' declined the huddle');
          else if(d.status==='missed')finish('No answer');
          else if(d.status==='ended')finish('Huddle ended');
          else if(d.sdp&&!answered){answered=true;quiet();status('Connecting…');return pc.setRemoteDescription({type:'answer',sdp:d.sdp});}
        }).catch(function(){});
      },2000);
    }

    if(!window.RTCPeerConnection||!navigator.mediaDevices){finish('This browser cannot huddle. Open the CRM in Chrome, Edge or Safari, over https.',true);return;}
    if(window.Notification&&Notification.permission==='default'){try{Notification.requestPermission();}catch(err){}}
    var go=null;
    try{go=JSON.parse(localStorage.getItem('mycrm_huddle_go'));localStorage.removeItem('mycrm_huddle_go');}catch(err){}
    if(go&&go.q===(join?'join='+join:'to='+to)&&Date.now()-go.at<60000){begin();return;}
    /* Opened from a link, the phone app or a refresh: the microphone waits for a click here. */
    var ok=document.createElement('button');ok.type='button';ok.className='btn hud-start';ok.textContent=join?'Join huddle':'Start huddle';
    ok.addEventListener('click',function(){ok.remove();if(!over)begin();});
    stage.appendChild(ok);status('Ready');
    /* While waiting for that click: close if the caller gives up. */
    if(join){timer=setInterval(function(){
      post('state',{id:join}).then(function(d){if(d.status!=='ringing'){ok.remove();finish(d.status==='active'?'Answered on another device':'Huddle call ended');}}).catch(function(){});
    },2000);}

    function begin(){
    clearInterval(timer);
    status('Allow the microphone…');
    navigator.mediaDevices.getUserMedia({audio:true}).catch(function(){return null;}).then(function(s){
      if(over){if(s)s.getTracks().forEach(function(t){t.stop();});return;}
      mic=s;var track=s?s.getAudioTracks()[0]:null;
      connect();
      if(join){
        return post('offer',{id:join}).then(function(d){
          peer(d.peer);status('Joining…');
          return pc.setRemoteDescription({type:'offer',sdp:d.sdp}).then(function(){
            var all=pc.getTransceivers();
            all.forEach(function(t,i){t.direction='sendrecv';sending[i]=t.sender;});
            pc.ondatachannel=function(e){channel(e.channel);};
            return (track?sending[0].replaceTrack(track):Promise.resolve())
              .then(function(){return pc.createAnswer();}).then(function(a){return pc.setLocalDescription(a);}).then(gathered)
              .then(function(){return post('answer',{id:join,sdp:pc.localDescription.sdp});}).then(watch);
          });
        });
      }
      sending=[pc.addTransceiver(track||'audio',{direction:'sendrecv'}),pc.addTransceiver('video',{direction:'sendrecv'}),
        pc.addTransceiver('video',{direction:'sendrecv'})].map(function(t){return t.sender;});
      channel(pc.createDataChannel('huddle'));
      return pc.createOffer().then(function(o){return pc.setLocalDescription(o);}).then(gathered)
        .then(function(){
          if(over)return;
          starting=post('start',{to:to,sdp:pc.localDescription.sdp}).then(function(d){
            id=d.id;
            if(over)return post('end',{id:id});
            status('Ringing…');watch();
            var ringing=function(){tone([[440,0,.4],[440,.6,.4]]);};ringing();ringback=setInterval(ringing,3000);
          });
          return starting;
        });
    }).catch(function(e){finish(e&&e.message?e.message:'Could not start the huddle.',true);});
    }
  }
})();
