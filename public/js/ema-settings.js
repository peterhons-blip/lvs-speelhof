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
    const previewData=document.getElementById('ema-recipient-preview-data');
    const previews=previewData?JSON.parse(previewData.textContent):{};
    function preview(row){
        const output=row.querySelector('[data-ema-recipient-preview]');
        if(!output)return;
        const type=row.querySelector('[data-ema-target]').value;
        let key=row.querySelector('[data-ema-value]').value;
        if(['teachers','mentors'].includes(type))key=row.querySelector('select[name$="[class_id]"]').value==='0'?'':row.querySelector('select[name$="[class_id]"]').value;
        if(['group_responsible','group_members'].includes(type))key=row.querySelector('select[name$="[group]"]').value;
        if(!Object.prototype.hasOwnProperty.call(previews,type)){
            output.textContent='Concrete ontvangers worden bepaald per EMA-aanvraag.';
            return;
        }
        if(!key){
            output.textContent=['user','role','function'].includes(type)?'Kies een ontvanger.':'Concrete ontvangers worden bepaald per EMA-aanvraag.';
            return;
        }
        const entry=Object.prototype.hasOwnProperty.call(previews[type],key)?previews[type][key]:{};
        const names=entry.eligible||[], excluded=entry.excluded||[];
        output.textContent=(names.length?names.length+' mogelijke ontvanger(s): '+names.join(', '):'Geen actieve ontvangers met EMA-inzagerecht.')
            +(excluded.length?' | Ontvangen geen bericht: '+excluded.join(', '):(!names.length?' Geen gekoppelde personeelsleden gevonden.':''));
    }
    const optionCache=new WeakMap();
    function target(row){
        const type=row.querySelector('[data-ema-target]');
        if(!type)return;
        const value=row.querySelector('[data-ema-value]');
        const required=['user','role','function'].includes(type.value);
        value.disabled=!required;
        value.required=required;
        const field=row.querySelector('[data-ema-value-field]');
        field.style.opacity=required?'1':'.45';
        if(row.classList.contains('ema-recipient-row'))field.hidden=!required;
        const previous=value.selectedOptions[0];
        const selected=previous?.dataset.targetType===type.value?previous.value:'';
        if(!optionCache.has(value)) {
            optionCache.set(value,Array.from(value.querySelectorAll('option[data-target-type]')).map(o=>({type:o.dataset.targetType,value:o.value,label:o.textContent})));
        }
        const labels={role:'Schoolrol',function:'Personeelsfunctie',user:'Personeelslid'};
        field.querySelector('label').textContent=labels[type.value]||'Ontvanger';
        value.replaceChildren(new Option('Kies...', ''));
        if(required) {
            for(const item of optionCache.get(value).filter(o=>o.type===type.value)){
                const option=new Option(item.label,item.value);
                option.dataset.targetType=item.type;
                value.add(option);
            }
            value.value=selected;
            if(value.selectedIndex<0)value.value='';
        }
        preview(row);
    }
    function counts(){
        form.querySelectorAll('[data-ema-recipient-list]').forEach(list=>{
            const event=list.dataset.emaRecipientList,n=list.children.length;
            const badge=form.querySelector('[data-ema-event-count="'+event+'"]');
            const empty=form.querySelector('[data-ema-recipient-empty="'+event+'"]');
            if(badge)badge.textContent=n+' extra '+(n===1?'regel':'regels');
            if(empty)empty.hidden=n!==0;
        });
    }
    form.querySelectorAll('[data-ema-row]').forEach(target);
    form.querySelectorAll('[data-ema-add-recipient]').forEach(button=>{
        button.addEventListener('click',()=>{
            const event=button.dataset.emaAddRecipient,list=document.getElementById('ema-recipient-'+event),template=document.getElementById('ema-recipient-template');
            if(!list||!template)return;
            if(form.querySelectorAll('[data-ema-recipient-list] > [data-ema-row]').length>=50){alert('Maximaal 50 ontvangersregels.');return;}
            list.insertAdjacentHTML('beforeend',template.innerHTML.replaceAll('__INDEX__',String(index++)).replaceAll('__EVENT__',event));
            target(list.lastElementChild);
            counts();dirty=true;
            list.lastElementChild.querySelector('[data-ema-target]').focus();
        });
    });
    counts();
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
        else if(e.target.closest('[data-ema-row]'))preview(e.target.closest('[data-ema-row]'));
    });
    form.addEventListener('click',e=>{
        const remove=e.target.closest('[data-ema-remove]');
        if(remove){
            const row=remove.closest('[data-ema-row]');
            if(row.parentElement===lists.steps&&lists.steps.children.length===1){alert('Behoud minstens één goedkeuringsstap.');return;}
            row.remove();renumber();counts();dirty=true;return;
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
