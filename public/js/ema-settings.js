(function(){
    const form=document.getElementById('ema-settings-form');
    if(!form)return;
    const lists={steps:document.getElementById('ema-step-list'),approval_rules:document.getElementById('ema-approval-list'),recipient_rules:document.getElementById('ema-recipient-list')};
    const limits={steps:8,approval_rules:50,recipient_rules:50};
    let index=1000,dirty=false;
    function renumber(){
        if(!lists.steps)return;
        Array.from(lists.steps.children).forEach(function(row,i){
            row.querySelector('[data-ema-step-number]').textContent=i+1;
            row.querySelectorAll('[data-step-field]').forEach(x=>{x.name='steps['+i+']['+x.dataset.stepField+']';});
        });
    }
    function target(row){
        const type=row.querySelector('[data-ema-target]');
        if(!type)return;
        const value=row.querySelector('[data-ema-value]');
        const required=['user','role'].includes(type.value);
        value.disabled=!required;
        value.required=required;
        row.querySelector('[data-ema-value-field]').style.opacity=required?'1':'.45';
        value.querySelectorAll('option[data-target-type]').forEach(o=>{o.disabled=o.dataset.targetType!==type.value;o.hidden=o.disabled;});
        if(value.selectedOptions[0]&&value.selectedOptions[0].disabled)value.value='';
    }
    form.querySelectorAll('[data-ema-row]').forEach(target);
    form.querySelectorAll('[data-ema-add]').forEach(button=>{
        button.addEventListener('click',()=>{
            const key=button.dataset.emaAdd,list=lists[key],template=document.getElementById('ema-template-'+key);
            if(!list||!template)return;
            if(list.children.length>=limits[key]){alert('Maximum bereikt.');return;}
            list.insertAdjacentHTML('beforeend',template.innerHTML.replaceAll('__INDEX__',String(index++)));
            target(list.lastElementChild);
            renumber();dirty=true;
        });
    });
    form.addEventListener('input',()=>{dirty=true;});
    form.addEventListener('change',e=>{
        dirty=true;
        if(e.target.matches('[data-ema-target]'))target(e.target.closest('[data-ema-row]'));
    });
    form.addEventListener('click',e=>{
        const remove=e.target.closest('[data-ema-remove]');
        if(remove){
            const row=remove.closest('[data-ema-row]');
            if(row.parentElement===lists.steps&&lists.steps.children.length===1){alert('Behoud minstens één goedkeuringsstap.');return;}
            row.remove();renumber();dirty=true;return;
        }
        const move=e.target.closest('[data-ema-move]');
        if(move&&lists.steps){
            const row=move.closest('[data-ema-row]');
            if(move.dataset.emaMove==='-1'&&row.previousElementSibling){lists.steps.insertBefore(row,row.previousElementSibling);dirty=true;}
            else if(move.dataset.emaMove==='1'&&row.nextElementSibling){lists.steps.insertBefore(row.nextElementSibling,row);dirty=true;}
            renumber();
        }
    });
    renumber();
    form.addEventListener('submit',()=>{dirty=false;});
    window.addEventListener('beforeunload',event=>{
        if(!dirty)return;
        event.preventDefault();event.returnValue='';
    });
})();
