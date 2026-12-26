/* Puts a CRM form on any website: <script async src=".../form-embed.js" data-form="FORM LINK"></script> */
(function(){
  var me=document.currentScript;
  if(!me||!me.getAttribute('data-form')) return;
  var url;
  try{url=new URL(me.getAttribute('data-form'),location.href);}catch(e){return;}
  if(url.protocol!=='https:'&&url.protocol!=='http:') return;
  url.searchParams.set('embed','1');
  new URLSearchParams(location.search).forEach(function(v,k){
    if(/^utm_(source|medium|campaign|term|content)$/.test(k)) url.searchParams.set(k,v.slice(0,100));
  });
  var frame=document.createElement('iframe');
  frame.src=url.href;
  frame.title='Enquiry form';
  frame.style.cssText='width:100%;height:600px;border:0;display:block';
  me.parentNode.insertBefore(frame,me.nextSibling);
  window.addEventListener('message',function(e){
    // Only our own frame on the CRM's own address is listened to.
    if(e.source!==frame.contentWindow||e.origin!==url.origin||!e.data||!e.data.mycrmForm) return;
    if(e.data.height>0) frame.style.height=Math.min(e.data.height,4000)+'px';
    if(typeof e.data.redirect==='string'&&/^https?:\/\//i.test(e.data.redirect)) location.href=e.data.redirect;
  });
})();
