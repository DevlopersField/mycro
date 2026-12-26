/* Form builder: add, remove, reorder fields (drag or arrows). The order on screen is the order saved. */
(function(){
  var list=document.getElementById('fm-fields'),add=document.getElementById('fm-add'),type=document.getElementById('fm-type');
  if(!list||!add||!type) return;
  var next=1000,drag=null;
  var many={dropdown:1,radio:1,checkbox:1};
  // PHP reads posted rows in the order they appear, so the numbers only need to be unique.
  function refresh(){
    Array.prototype.forEach.call(type.options,function(o){
      o.disabled=!many[o.value]&&!!list.querySelector('[data-type="'+o.value+'"]');
    });
    if(type.selectedOptions[0]&&type.selectedOptions[0].disabled){
      var free=Array.prototype.find.call(type.options,function(o){return !o.disabled;});
      if(free) type.value=free.value;
    }
  }
  add.addEventListener('click',function(){
    var t=document.querySelector('template[data-fm-template="'+type.value+'"]');
    if(!t) return;
    var box=document.createElement('ol');
    box.innerHTML=t.innerHTML.replace(/__i__/g,String(next++));
    var row=box.firstElementChild;
    list.appendChild(row);
    var input=row.querySelector('input:not([type="hidden"])'); if(input) input.focus();
    refresh();
  });
  list.addEventListener('click',function(e){
    var b=e.target.closest('[data-fm]'); if(!b) return;
    var row=b.closest('.fm-field'),op=b.getAttribute('data-fm');
    if(op==='remove') row.remove();
    else if(op==='up'&&row.previousElementSibling) list.insertBefore(row,row.previousElementSibling);
    else if(op==='down'&&row.nextElementSibling) list.insertBefore(row.nextElementSibling,row);
    if(op!=='remove') b.focus();
    refresh();
  });
  // Dragging starts on the title bar only, so text in the inputs can still be selected.
  var handle=false;
  list.addEventListener('pointerdown',function(e){handle=!!e.target.closest('.fm-head')&&!e.target.closest('button');});
  list.addEventListener('dragstart',function(e){
    if(!handle){e.preventDefault();return;}
    drag=e.target.closest('.fm-field');
    if(drag){e.dataTransfer.effectAllowed='move';e.dataTransfer.setData('text/plain','');drag.classList.add('dragging');}
  });
  list.addEventListener('dragover',function(e){
    if(!drag) return;
    e.preventDefault();
    var over=e.target.closest('.fm-field'); if(!over||over===drag) return;
    var box=over.getBoundingClientRect();
    list.insertBefore(drag,e.clientY>box.top+box.height/2?over.nextElementSibling:over);
  });
  list.addEventListener('drop',function(e){e.preventDefault();});
  list.addEventListener('dragend',function(){if(drag){drag.classList.remove('dragging');drag=null;}});
  refresh();
})();
