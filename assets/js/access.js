/* Features & Access: unsaved marker, reset confirmation, dimmed rows for screens that are off. */
(function(){
  document.querySelectorAll('[data-ax-form]').forEach(function(form){
    var note=form.querySelector('[data-ax-unsaved]');
    var dirty=false;
    form.addEventListener('change',function(e){if(e.target.matches('[data-ax-find]'))return;dirty=true;if(note)note.hidden=false;});
    form.addEventListener('submit',function(){dirty=false;});
    addEventListener('beforeunload',function(e){if(dirty)e.preventDefault();});
  });
  document.querySelectorAll('[data-ax-confirm]').forEach(function(button){
    button.addEventListener('click',function(e){if(!window.confirm(button.dataset.axConfirm))e.preventDefault();});
  });
  /* The column names stop right under the top bar, whatever its height. */
  var top=document.querySelector('.topbar'),matrix=document.querySelector('.ax-form');
  if(top&&matrix){
    var place=function(){matrix.style.setProperty('--ax-top',top.offsetHeight+'px');};
    place();addEventListener('resize',place);
  }
  var find=document.querySelector('[data-ax-find]');
  if(find){
    find.addEventListener('keydown',function(e){if(e.key==='Enter')e.preventDefault();}); /* Enter must not save the form */
    find.addEventListener('input',function(){
      var q=find.value.trim().toLowerCase(),any=false;
      document.querySelectorAll('.ax-screens tbody').forEach(function(group){
        var hit=false;
        group.querySelectorAll('tr:not(.ax-group)').forEach(function(tr){var ok=tr.cells[0].textContent.toLowerCase().indexOf(q)>-1;tr.hidden=!ok;hit=hit||ok;});
        group.hidden=!hit;any=any||hit;
      });
      document.querySelector('[data-ax-none]').hidden=any;
    });
  }
  function dim(box){box.closest('tr').classList.toggle('ax-off',!box.checked);}
  /* Phones show each row as a card, so every cell needs its column name. */
  document.querySelectorAll('.ax-table').forEach(function(table){
    var heads=Array.from(table.querySelectorAll('thead th')).map(function(th){return th.textContent.trim();});
    table.querySelectorAll('tbody tr').forEach(function(tr){
      Array.from(tr.cells).forEach(function(cell,i){if(cell.tagName==='TD'&&heads[i])cell.setAttribute('data-label',heads[i]);});
    });
    table.classList.add('ax-labelled');
  });
  document.querySelectorAll('.ax-table input[name^="on["]').forEach(function(box){dim(box);box.addEventListener('change',function(){dim(box);});});
})();

/* Sidebar "More": remember open or closed, close with Escape. */
(function(){
  var more=document.querySelector('details.nav-more');
  if(!more)return;
  var key='mycrmNavMore',summary=more.querySelector('summary');
  try{if(localStorage.getItem(key)==='1'&&!more.open&&localStorage.getItem('mycrm_sidebar_collapsed')!=='1')more.open=true;}catch(e){}
  var rail=document.querySelector('.sidebar-toggle');
  if(rail)rail.addEventListener('click',function(){if(document.body.classList.contains('sidebar-collapsed'))more.open=false;});
  if(document.body.classList.contains('sidebar-collapsed'))more.open=false;
  summary.addEventListener('click',function(e){
    /* Icon-only rail: show the labels first instead of stacking unnamed icons. */
    if(document.body.classList.contains('sidebar-collapsed')){
      e.preventDefault();
      var toggle=document.querySelector('.sidebar-toggle');
      if(toggle)toggle.click();
      more.open=true;
      try{localStorage.setItem(key,'1');}catch(x){}
      return;
    }
    var next=!more.open;
    try{localStorage.setItem(key,next?'1':'0');}catch(e){}
    if(next)setTimeout(function(){var nav=more.closest('nav');if(nav)nav.scrollTop+=Math.min(more.getBoundingClientRect().bottom-nav.getBoundingClientRect().bottom,more.getBoundingClientRect().top-nav.getBoundingClientRect().top);},30);
  });
  more.addEventListener('keydown',function(e){if(e.key==='Escape'&&more.open){more.open=false;try{localStorage.setItem(key,'0');}catch(x){}summary.focus();}});
})();
