/* MyCRM chart tooltips: hover, tap and keyboard focus on any [data-tip] mark. */
(function(){
  'use strict';
  var tip=document.createElement('div'),current=null;
  tip.id='mc-tip';tip.setAttribute('role','tooltip');tip.hidden=true;
  document.body.appendChild(tip);

  function mark(t){return t&&t.closest?t.closest('[data-tip]'):null;}
  function place(x,y){
    var w=tip.offsetWidth,h=tip.offsetHeight,vw=document.documentElement.clientWidth;
    var left=Math.max(8,Math.min(x-w/2,vw-w-8)),top=y-h-12;
    if(top<8)top=y+16;
    tip.style.left=left+'px';tip.style.top=top+'px';
  }
  function show(el,x,y){
    if(current!==el){hide();current=el;tip.textContent=el.getAttribute('data-tip');el.setAttribute('aria-describedby','mc-tip');}
    tip.hidden=false;
    if(x===undefined){var r=el.getBoundingClientRect();x=r.left+r.width/2;y=r.top;}
    place(x,y);
  }
  function hide(){
    if(current)current.removeAttribute('aria-describedby');
    current=null;tip.hidden=true;
  }
  document.addEventListener('pointermove',function(e){
    if(e.pointerType==='touch')return;
    var el=mark(e.target);
    if(el)show(el,e.clientX,e.clientY);else if(current&&document.activeElement!==current)hide();
  });
  /* A tap or click shows the tooltip; tapping anywhere else closes it. */
  document.addEventListener('click',function(e){
    var el=mark(e.target);
    if(el)show(el,e.clientX||undefined,e.clientY||undefined);else hide();
  });
  document.addEventListener('focusin',function(e){var el=mark(e.target);if(el)show(el);});
  document.addEventListener('focusout',hide);
  document.addEventListener('keydown',function(e){if(e.key==='Escape')hide();});
  window.addEventListener('scroll',hide,{passive:true,capture:true});
  window.addEventListener('resize',hide);
})();
