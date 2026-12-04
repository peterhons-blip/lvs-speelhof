(function(){
    const start=document.getElementById('starts_at'),end=document.getElementById('ends_at');
    const lists={lesson:document.getElementById('ema-lesson-rows'),supervision:document.getElementById('ema-supervision-rows')};
    if(!start||!end||!lists.lesson||!lists.supervision)return;
    const limits={lesson:40,supervision:20};
    let index=1000;
    let previousStart=start.value.slice(0,10);
    function dates(resetOld){
        const min=start.value.slice(0,10),max=end.value.slice(0,10);
        Object.values(lists).forEach(list=>list.querySelectorAll('[data-ema-date]').forEach(input=>{
            input.min=min;input.max=max;
            if(!input.value || (resetOld && input.value===previousStart))input.value=min;
        }));
        previousStart=min;
    }
    function other(row){
        const select=row.querySelector('[data-ema-supervision-place]'),input=row.querySelector('[data-ema-other-place]');
        if(!select||!input)return;
        input.hidden=select.value!=='Andere';input.disabled=input.hidden;
    }
    function empty(){
        document.getElementById('ema-no-supervisions').hidden=lists.supervision.children.length>0;
    }
    function wire(row){
        row.querySelectorAll('input[type=date]').forEach(input=>input.addEventListener('click',()=>{
            if(typeof input.showPicker==='function')try{input.showPicker();}catch(_){}
        }));
        other(row);
    }
    Object.values(lists).forEach(list=>Array.from(list.children).forEach(wire));
    document.querySelectorAll('[data-ema-school-add]').forEach(button=>button.addEventListener('click',()=>{
        const kind=button.dataset.emaSchoolAdd,list=lists[kind];
        if(list.children.length>=limits[kind]){alert('Maximum bereikt.');return;}
        list.insertAdjacentHTML('beforeend',document.getElementById('ema-'+kind+'-template').innerHTML.replaceAll('__INDEX__',String(index++)));
        wire(list.lastElementChild);dates(false);empty();
    }));
    Object.values(lists).forEach(list=>{
        list.addEventListener('click',e=>{
            const button=e.target.closest('[data-ema-school-remove]');
            if(button){button.closest('[data-ema-school-row]').remove();empty();}
        });
        list.addEventListener('change',e=>{
            if(e.target.matches('[data-ema-supervision-place]'))other(e.target.closest('[data-ema-school-row]'));
        });
    });
    start.addEventListener('change',()=>dates(true));
    end.addEventListener('change',()=>dates(false));
    dates(false);empty();
})();
