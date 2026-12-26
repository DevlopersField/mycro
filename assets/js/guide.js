/* Guide page: search inside the guide, and the ticks of the setup checklist. No request leaves the page. */
(function(){
  'use strict';
  var body=document.querySelector('.guide-body');
  if(!body)return;

  /* Checklist ticks, kept in this browser. */
  var KEY='mycrmGuideTicks',ticks={};
  try{ticks=JSON.parse(localStorage.getItem(KEY))||{};}catch(e){}
  [].forEach.call(body.querySelectorAll('[data-guide-tick]'),function(c){
    var k=c.getAttribute('data-guide-tick');
    c.checked=!!ticks[k];
    c.addEventListener('change',function(){
      if(c.checked)ticks[k]=1;else delete ticks[k];
      try{localStorage.setItem(KEY,JSON.stringify(ticks));}catch(e){}
    });
  });

  var box=document.getElementById('guide-search'),input=document.getElementById('gds-input'),list=document.getElementById('gds-list'),
    clear=document.getElementById('gds-clear'),status=document.getElementById('gds-status'),toc=document.querySelector('.guide-toc');
  if(!box||!input||!list||!clear||!status)return;

  /* Words that say nothing about the topic, English and Hinglish. */
  var STOP={};
  ('a an the to of in on for is are am be do does did how what where when why which who can could should i my me we our you your it its this that with and or if not '
    +'please want need help guide right like '
    +'kaise kese kaisey kya kyu kyun kyon kab kaha kahan kahaan ka ki ke ko se me mein main mai hai he hain ho hota hoti hote raha rahi rahe gaya aa aata aati aana '
    +'kar kare karen karna karne karu karun karo kr krna krne kro mera meri mere mujhe apna apni apne hum nahi nahin nhi nai mat aur ya par pe wala wali chahiye chaiye koi ek bhai batao '
    +'कैसे क्या क्यों कहाँ कहां कब का की के को से में मैं है हैं हो होता करें करे करना करो करूं मेरा मेरी मेरे मुझे अपना अपनी नहीं और या पर').split(' ').forEach(function(w){STOP[w]=1;});

  /* Word in the box: words to look for in the guide. "+" keeps the typed word too. */
  var SYN={};
  ('no nos num nambar numbar numbr नंबर नम्बर=number|phone number;number=+|sim;sim=+|number;'
    +'wapp wa wp whatsap whatapp watsapp watsap whatsup whtsapp व्हाट्सएप व्हाट्सऐप=whatsapp;'
    +'create make generate gernate genrate generat banana banaye banao banaen बनाना बनाएं=create|make|generate|get a number|new;'
    +'add jodna jodo jode jodne lagana lagaye dalna dale जोड़ना जोड़ें=add|create|new;'
    +'connect link pair pairing=+|connect|link|pair;judna=connect|pair;'
    +'delete remove hatana hataye hatao mitana हटाना=delete|remove|uninstall|bin;'
    +'send bhejna bheje bhejo bhejne भेजना भेजें=send;message messages msg msgs sms sandesh मैसेज संदेश=message;'
    +'start chalu shuru chalana शुरू चालू=start|turn on|set up|on;stop band rokna roko बंद=stop|turn off|off|deactivate;'
    +'setup setting=set up|setup|settings;install download=+|download|install;'
    +'problem problems issue error galti dikkat kharab समस्या दिक्कत=problem|fix|error|troubleshooting;fix thik theek sahi=fix|problem;'
    +'lost kho khoya gum=lost;find dhundhna dhoondhna dhundo milna mil mile milega milta search ढूंढना=find|search;'
    +'customer customers client clients grahak ग्राहक=customer|lead;lead leads लीड=lead;naya nayi naye new नया=new|add;purana purani old=old;'
    +'staff employee member members user karmchari स्टाफ=team|member;team टीम=team;permission permissions access rights ijazat=permission|access|role|allow;'
    +'reply replies jawab uttar जवाब=reply|answer;sikhana teach train training=teach|train;bot chatbot robot बॉट=bot|chatbot;'
    +'alert alerts notification notifications ghanti soochna suchna सूचना=alert|notification;remind reminder yaad=reminder|follow-up;'
    +'call calls कॉल=call;recording recordings record rikording awaz audio रिकॉर्डिंग=recording|audio;'
    +'mobile fon fone phone मोबाइल फोन=phone|mobile;app apk application ऐप=app|apk;iphone ios apple=iphone;'
    +'free muft फ्री मुफ्त=free;paid paisa paise charge charges cost price kharcha kharch rate पैसा=paid|price|charge|bill;'
    +'language bhasha hindi भाषा हिंदी=language|hindi;photo image tasveer pic video=image|video|link;'
    +'followup followups=follow-up;visit visits=site visit;booking payment payments=booking|payment|token;'
    +'website site web वेबसाइट=website;facebook fb insta instagram ads ad=meta|facebook|ads;excel sheet csv import=import|csv;export=export;'
    +'password passwd पासवर्ड=password;login signin लॉगिन=log in|login;logout=sign out|disconnect|log in;'
    +'dashboard=dashboard;report reports रिपोर्ट=report;automatic auto automation automations=automatic|automation;'
    +'time samay timing schedule समय=time|schedule;roj daily rozana subah=every day|daily|every morning;'
    +'update upgrade अपडेट=update;backup=back up|backup;safe security secure=security|private;qr scan code=qr|scan|code;business vyapar bijnes=business').split(';').forEach(function(row){
      var p=row.split('='),to=p[1].split('|');
      p[0].split(' ').forEach(function(w){SYN[w]=to.map(function(x){return x==='+'?w:x;});});
    });

  var WORD=/[\p{L}\p{N}][\p{L}\p{M}\p{N}]*/gu;
  function words(s){return (s.toLowerCase().match(WORD)||[]);}
  function text(n){return n.textContent.replace(/\s+/g,' ').trim();}

  /* Index: one entry per sub-heading, with its steps. The elements stay the same when polish.js folds the sections. */
  var sections=[],entries=[],vocab={};
  [].forEach.call(body.querySelectorAll('section[id]'),function(sec){
    var h2=sec.querySelector('h2'),s={el:sec,title:h2?text(h2):sec.id,link:toc&&toc.querySelector('a[href="#'+sec.id+'"]')},cur;
    function open(head,el){cur={s:s,head:head,el:el,blocks:[]};entries.push(cur);}
    open('',h2||sec);sections.push(s);
    [].forEach.call(sec.querySelectorAll('h3,summary,li,p,tr,figcaption,pre,.guide-note,.guide-tip'),function(n){
      if(n.matches('h3,summary')){open(text(n),n);return;}
      if(n.closest('thead')||n.querySelector('li,p,tr'))return;
      var t=n.tagName==='TR'?[].map.call(n.cells,text).join(': '):text(n);if(t)cur.blocks.push({el:n,t:t});
    });
    words(sec.textContent).forEach(function(w){vocab[w]=1;});
  });

  /* Spelling distance, with swapped letters counted once. Stops counting above max. */
  function distance(a,b,max){
    if(Math.abs(a.length-b.length)>max)return max+1;
    var p2,p=[],c,i,j;
    for(j=0;j<=b.length;j++)p[j]=j;
    for(i=1;i<=a.length;i++){
      c=[i];
      for(j=1;j<=b.length;j++){
        c[j]=Math.min(p[j]+1,c[j-1]+1,p[j-1]+(a[i-1]===b[j-1]?0:1));
        if(i>1&&j>1&&a[i-1]===b[j-2]&&a[i-2]===b[j-1])c[j]=Math.min(c[j],p2[j-2]+1);
      }
      p2=p;p=c;
    }
    return p[b.length];
  }
  var known=Object.keys(vocab).concat(Object.keys(SYN)).filter(function(w){return w.length>3;});
  function has(w){return known.some(function(v){return v.indexOf(w)===0;});}
  function nearest(w){
    var max=w.length>6?2:w.length>4?1:0,best='',d=max+1;
    if(max)known.forEach(function(v){if(v[0]!==w[0])return;var x=distance(w,v,max);if(x<d){d=x;best=v;}});
    return best;
  }
  /* A term matches at the start of a word. A term of up to three letters must be the whole word, except the one still being typed. Spaces also match hyphens. */
  function pattern(alts,typing){
    return '(?<![\\p{L}\\p{M}\\p{N}])(?:'+alts.slice().sort(function(a,b){return b.length-a.length;}).map(function(a){
      var p=a.replace(/[.*+?^${}()|[\]\\]/g,'\\$&').replace(/[\s-]+/g,'[\\s\\-]+');
      return a.length<4&&!typing?p+'s?(?![\\p{L}\\p{M}\\p{N}])':p;
    }).join('|')+')';
  }
  function parse(q){
    var all=words(q.replace(/follow[\s-]*up/gi,'followup')),use=all.filter(function(w){return !STOP[w]&&(w.length>1||/\d/.test(w));});
    use=use.length?use:all;
    return use.map(function(w,i){
      var alts=SYN[w];
      if(!alts&&!has(w)){var n=nearest(w);if(n)alts=SYN[n]||[n];}
      return new RegExp(pattern(alts||[w],!alts&&i===use.length-1),'iu');
    });
  }

  function hits(terms,t){return terms.map(function(r){return r.test(t);});}
  function count(a){return a.filter(Boolean).length;}
  function find(q){
    var terms=parse(q),found=[],top=0;
    if(!terms.length)return {terms:terms,found:found,full:true};
    entries.forEach(function(e){
      var ti=hits(terms,e.s.title),he=hits(terms,e.head),seen=ti.map(function(v,i){return v||he[i];}),best=null,most=0,sum=0;
      e.blocks.forEach(function(b){
        var h=hits(terms,b.t),n=count(h);
        h.forEach(function(v,i){if(v)seen[i]=true;});
        sum+=n;if(n>most){most=n;best=b;}
      });
      if(!most&&!count(he)&&(e.head||!count(ti)))return; // only the section title matched: its first entry stands for it
      var n=count(seen);top=Math.max(top,n);
      found.push({e:e,n:n,best:best,score:count(ti)*4+count(he)*6+most*3+Math.min(sum,6)*.5+(e.head?0:count(ti)*4)});
    });
    if(top<terms.length/2)top=Infinity;
    found=found.filter(function(f){return f.n===top;}).sort(function(a,b){return b.score-a.score;});
    return {terms:terms,found:found,full:top===terms.length};
  }

  /* ---- highlight ---- */
  function unmark(root){
    [].forEach.call(root.querySelectorAll('mark.gds-mark'),function(m){var p=m.parentNode;p.replaceChild(document.createTextNode(m.textContent),m);p.normalize();});
  }
  function mark(root,terms){
    var all=new RegExp(terms.map(function(r){return r.source;}).join('|'),'giu'),walk=document.createTreeWalker(root,NodeFilter.SHOW_TEXT),nodes=[],n;
    while((n=walk.nextNode()))if(!/^(SCRIPT|STYLE)$/.test(n.parentNode.nodeName))nodes.push(n);
    nodes.forEach(function(t){
      var s=t.data,at=0,m,out=null;all.lastIndex=0;
      while((m=all.exec(s))&&m[0]){
        out=out||document.createDocumentFragment();
        out.appendChild(document.createTextNode(s.slice(at,m.index)));
        var k=document.createElement('mark');k.className='gds-mark';k.textContent=m[0];out.appendChild(k);
        at=m.index+m[0].length;
      }
      if(out){out.appendChild(document.createTextNode(s.slice(at)));t.parentNode.replaceChild(out,t);}
    });
  }

  /* ---- results ---- */
  var rows=[],active=-1,terms=[];
  function show(on){list.hidden=!on||!rows.length;input.setAttribute('aria-expanded',String(!list.hidden));if(list.hidden)choose(-1);}
  function choose(i){
    if(rows[active])rows[active].el.setAttribute('aria-selected','false');
    active=rows.length&&i>=0?i%rows.length:-1;
    if(active<0){input.removeAttribute('aria-activedescendant');return;}
    var el=rows[active].el;el.setAttribute('aria-selected','true');input.setAttribute('aria-activedescendant',el.id);
    if(el.offsetTop<list.scrollTop)list.scrollTop=el.offsetTop;
    else if(el.offsetTop+el.offsetHeight>list.scrollTop+list.clientHeight)list.scrollTop=el.offsetTop+el.offsetHeight-list.clientHeight;
  }
  function snippet(t){
    if(t.length<=110)return t;
    var at=Math.min.apply(null,terms.map(function(r){var i=t.search(r);return i<0?t.length:i;})),from=at>70?t.lastIndexOf(' ',at-30)+1:0;
    return (from?'… ':'')+t.slice(from,from+110).replace(/\s+\S*$/,'')+' …';
  }
  function part(cls,t){var s=document.createElement('span');s.className=cls;s.textContent=t;if(terms.length)mark(s,terms);return s;}

  function reset(){
    sections.forEach(function(s){s.el.classList.remove('gds-hide');if(s.link)s.link.classList.remove('gds-hide');});
    unmark(body);rows=[];list.textContent='';status.textContent='';box.classList.remove('is-on');show(false);
  }
  function run(){
    var q=input.value.trim();
    clear.hidden=!input.value;
    reset();terms=[];
    if(!q)return;
    var r=find(q),keep=[],per={};terms=r.terms;
    if(!terms.length)return;
    box.classList.add('is-on');
    r.found.forEach(function(f){if(keep.indexOf(f.e.s)<0)keep.push(f.e.s);});
    if(!keep.length){status.textContent='No results for “'+q+'”. Try a shorter word, like “number”, “alert” or “recording”.';return;}
    sections.forEach(function(s){
      var hide=keep.indexOf(s)<0;
      s.el.classList.toggle('gds-hide',hide);if(s.link)s.link.classList.toggle('gds-hide',hide);
      if(!hide)mark(s.el,terms);
    });
    r.found.filter(function(f){var id=f.e.s.el.id;per[id]=(per[id]||0)+1;return per[id]<=2;}).slice(0,8).forEach(function(f,i){
      var o=document.createElement('div');o.className='gds-row';o.id='gds-row-'+i;o.setAttribute('role','option');o.setAttribute('aria-selected','false');
      o.appendChild(part('gds-title',f.e.head||f.e.s.title));
      if(f.e.head)o.appendChild(part('gds-in',f.e.s.title));
      if(f.best)o.appendChild(part('gds-text',snippet(f.best.t)));
      o.addEventListener('click',function(){go(f);});
      list.appendChild(o);rows.push({el:o,f:f});
    });
    status.textContent=(r.full?'':'No exact match. Closest: ')+keep.length+(keep.length===1?' topic':' topics')+' found. Other topics are hidden.';
    list.scrollTop=0;show(true);
  }
  function go(f){
    var sec=f.e.s.el,head=sec.querySelector('.guide-head'),to=f.best&&!f.e.head?f.best.el:f.e.el,d;
    if(head&&head.getAttribute('aria-expanded')==='false')head.click();
    for(d=to.closest('details');d;d=d.parentElement.closest('details'))d.open=true;
    if(to.tagName==='H2'||(f.best&&!f.e.head&&sec.querySelector('h2').contains(to)))to=sec;
    show(false);input.blur();
    try{history.replaceState(history.state,'','#'+sec.id);}catch(e){}
    to.setAttribute('tabindex','-1');to.focus({preventScroll:true});
    to.scrollIntoView({block:'start'});
    var flash=f.best?f.best.el:to;
    flash.classList.remove('gds-flash');void flash.offsetWidth;flash.classList.add('gds-flash');
    setTimeout(function(){flash.classList.remove('gds-flash');},2200);
  }
  function wipe(){input.value='';run();}

  var timer;
  input.addEventListener('input',function(){clear.hidden=!input.value;clearTimeout(timer);timer=setTimeout(run,80);});
  input.addEventListener('focus',function(){show(true);});
  input.addEventListener('click',function(){show(true);});
  input.addEventListener('keydown',function(e){
    if(e.isComposing)return;
    if(e.key==='ArrowDown'||e.key==='ArrowUp'){
      if(!rows.length)return;
      e.preventDefault();
      if(list.hidden)show(true);
      choose(e.key==='ArrowDown'?active+1:(active<1?rows.length:active)-1);
    }else if(e.key==='Enter'){
      e.preventDefault();clearTimeout(timer);
      var i=active,was=rows[i];run();
      if(was&&rows[i]&&rows[i].f.e===was.f.e)go(rows[i].f);else if(rows.length)go(rows[0].f);
    }else if(e.key==='Escape'){
      e.preventDefault();if(!list.hidden)show(false);else wipe();
    }else if(e.key==='Tab')show(false);
  });
  clear.addEventListener('click',function(){wipe();input.focus();});
  list.addEventListener('mousedown',function(e){e.preventDefault();}); // keep the focus in the box while a result is tapped
  document.addEventListener('pointerdown',function(e){if(!box.contains(e.target))show(false);});
  /* A link to a topic that the search has hidden: show every topic again first. */
  function unhide(hash){
    var t=hash.length>1&&document.getElementById(hash.slice(1)),s=t&&t.closest('section.gds-hide');
    if(s)wipe();
  }
  document.addEventListener('click',function(e){var a=e.target.closest&&e.target.closest('a[href^="#"]');if(a)unhide(a.getAttribute('href'));},true);
  addEventListener('hashchange',function(){unhide(location.hash);});
  addEventListener('beforeprint',function(){if(input.value)wipe();});

  box.hidden=false;
  if(input.value)run(); // the browser kept the text after Back
})();
