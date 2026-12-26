/* Pipeline editor: add, reorder (drag or arrows). Row order in the form is the stage order. */
(function(){
  var list=document.getElementById('pl-stages'),add=document.getElementById('pl-add'),tpl=document.getElementById('pl-template');
  if(!list||!add||!tpl) return;
  var next=1000,dragged=null;
  // PHP keeps the order fields arrive in, so renumbering is not needed; new rows only need a unique index.
  add.addEventListener('click',function(){
    var box=document.createElement('ol');
    box.innerHTML=tpl.innerHTML.split('__i__').join(String(next++));
    list.appendChild(box.firstElementChild);
    list.lastElementChild.querySelector('.pl-name input').focus();
  });
  list.addEventListener('click',function(e){
    var b=e.target.closest('[data-pl]'); if(!b) return;
    var row=b.closest('.pl-stage');
    if(b.getAttribute('data-pl')==='up'&&row.previousElementSibling) list.insertBefore(row,row.previousElementSibling);
    if(b.getAttribute('data-pl')==='down'&&row.nextElementSibling) list.insertBefore(row.nextElementSibling,row);
    b.focus();
  });
  list.addEventListener('dragstart',function(e){dragged=e.target.closest('.pl-stage');if(dragged){dragged.classList.add('dragging');e.dataTransfer.effectAllowed='move';e.dataTransfer.setData('text/plain','');}});
  list.addEventListener('dragend',function(){if(dragged) dragged.classList.remove('dragging');dragged=null;});
  list.addEventListener('dragover',function(e){
    var over=e.target.closest('.pl-stage'); if(!dragged||!over) return;
    e.preventDefault();
    if(over===dragged) return;
    var r=over.getBoundingClientRect();
    list.insertBefore(dragged,e.clientY<r.top+r.height/2?over:over.nextSibling);
  });
})();
