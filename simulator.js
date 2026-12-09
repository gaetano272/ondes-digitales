(() => {
  const form = document.querySelector('#price-simulator');
  if(!form) return;
  const P=OndeProject;
  const steps=[...form.querySelectorAll('.sim-step')];
  const total=steps.length;
  let current=1;
  let sources=P.origin(location.search);
  const checked = name => [...form.elements].find(e=>e.name===name && e.checked && (!e.disabled || name==='features'));
  const group = name => [...form.querySelectorAll('input')].filter(e=>e.name===name);
  const datum = input => input ? {...input.dataset,value:input.value} : null;
  const title=document.querySelector('#sim-title');
  const titles=['Quel type de projet souhaitez-vous ?','Quel niveau de conception ?','Quelle technologie préférez-vous ?','Quelle est la taille du projet ?','Quelles options sont utiles ?','Quel suivi après la mise en ligne ?','Votre projet, avant le devis'];
  let result;
  const stored=P.read('ondeSimulator');
  if(P.record(stored?.choices)) {
    for(const input of form.querySelectorAll('input[type="radio"],input[type="checkbox"]')) {
      if(input.disabled)continue;
      const value=stored.choices[input.name];
      input.checked=input.name==='features'?Array.isArray(value)&&value.includes(input.dataset.label):value===input.value;
    }
    for(const key of ['clientName','clientEmail','sector','projectLocation','message'])form.elements[key].value=P.clean(stored.fields?.[key],key==='message'?6000:300);
    if(!sources.length)sources=Array.isArray(stored.origin)?stored.origin.filter(P.record).slice(0,2):[];
    if(Number.isInteger(stored.current))current=Math.max(1,Math.min(total,stored.current));
  }
  // A visual reference never silently selects a project type.
  const params=new URLSearchParams(location.search);
  const type=params.get('projet');
  if(type) {const option=group('projectType').find(i=>i.value===type);if(option){option.checked=true;current=1;}}
  if(params.has('modele') || params.has('inspiration'))current=1;
  const maintenanceParam=params.get('maintenance');
  if(Object.hasOwn(P.plans,maintenanceParam)) {
    location.replace(`contact.html?maintenance=${encodeURIComponent(maintenanceParam)}#formulaire`);
    return;
  }
  function compatibility() {
    const project=checked('projectType')?.value;
    for(const input of group('cms')) {
      const allowed=(input.closest('label').dataset.compatible || '').split(' ').includes(project || 'unknown');
      input.disabled=!allowed;
      input.closest('label').classList.toggle('disabled',!allowed);
      if(!allowed)input.checked=false;
    }
    const ecommerce=project==='ecommerce';
    document.querySelector('#pages-scope').hidden=ecommerce;
    document.querySelector('#products-scope').hidden=!ecommerce;
    for(const input of group('products')){input.disabled=!ecommerce;if(!ecommerce)input.checked=false;}
    for(const input of group('pages')){
      input.disabled=ecommerce || (project==='landing'&&input.value!=='1');
      if(input.disabled)input.checked=false;
      input.closest('label').classList.toggle('disabled',input.disabled);
    }
    if(project==='landing')group('pages').find(i=>i.value==='1').checked=true;
  }
  function missing(step) {
    return ({1:!checked('projectType'),2:!checked('designLevel'),3:!checked('cms'),4:!checked(checked('projectType')?.value==='ecommerce'?'products':'pages'),6:!checked('maintenance')})[step] || false;
  }
  function save() {
    const choices={};
    for(const name of ['projectType','designLevel','cms','pages','products','maintenance'])choices[name]=checked(name)?.value || '';
    choices.features=group('features').filter(i=>i.checked&&!i.disabled).map(i=>i.dataset.label);
    const fields={};for(const key of ['clientName','clientEmail','sector','projectLocation','message'])fields[key]=form.elements[key].value;
    return P.write('ondeSimulator',{choices,fields,current,origin:sources});
  }
  function data() {
    const ecommerce=checked('projectType')?.value==='ecommerce';
    return {project:checked('projectType')?.dataset.label || 'Projet à définir',design:checked('designLevel')?.dataset.label,cms:checked('cms')?.dataset.label,pages:checked(ecommerce?'products':'pages')?.dataset.label,scopeLabel:ecommerce?'Catalogue':'Pages',features:group('features').filter(i=>i.checked).map(i=>i.dataset.label),maintenance:checked('maintenance')?.dataset.label,monthly:result.monthly,range:result.ready&&!result.custom?`${P.euro(result.low)} — ${P.euro(result.high)}`:'Sur étude',deposit:result.ready&&!result.custom?P.euro(result.deposit):'À définir',name:form.elements.clientName.value.trim(),email:form.elements.clientEmail.value.trim(),sector:form.elements.sector.value.trim(),location:form.elements.projectLocation.value.trim(),message:form.elements.message.value.trim(),origin:sources};
  }
  function update() {
    compatibility();
    const project=checked('projectType');
    result=P.estimate({project:datum(project),design:datum(checked('designLevel')),cms:datum(checked('cms')),scope:datum(checked(project?.value==='ecommerce'?'products':'pages')),features:group('features').filter(i=>i.checked).map(datum),maintenance:datum(checked('maintenance'))});
    document.querySelector('#live-project').textContent=project?.dataset.label || 'Votre projet à définir';
    document.querySelector('#market-reference').textContent=project&&project.value!=='unknown'?`Dès ${P.euro(Number(project.dataset.marketMin))} · selon périmètre`:'Choisissez le format adapté';
    const lines=[];
    if(sources.length)lines.push(['Origine',P.originText(sources)]);
    for(const [name,label] of [['designLevel','Conception'],['cms','Technologie'],[project?.value==='ecommerce'?'products':'pages',project?.value==='ecommerce'?'Catalogue':'Pages'],['maintenance','Suivi']]){const input=checked(name);if(input)lines.push([label,input.dataset.label]);}
    for(const input of group('features').filter(i=>i.checked))lines.push([input.dataset.label,Number(input.dataset.price)?`Base +${P.euro(Number(input.dataset.price))}`:'Inclus']);
    renderLines(document.querySelector('#live-lines'),lines);
    document.querySelector('#live-range').textContent=!result.ready?'Complétez les étapes 1 à 6':result.custom?'À définir ensemble':`${P.euro(result.low)} — ${P.euro(result.high)}`;
    document.querySelector('#live-deposit').textContent=result.ready&&!result.custom?P.euro(result.deposit):'À définir après estimation';
    document.querySelector('#live-monthly-wrap').hidden=!result.monthly;
    document.querySelector('#live-monthly').textContent=`${P.euro(result.monthly)}/mois`;
    document.querySelector('#sim-origin').hidden=!sources.length;
    document.querySelector('#sim-origin').textContent=P.originText(sources);
  }
  function render(focus=false) {
    update();
    steps.forEach((step,index)=>{const active=index===current-1;step.classList.toggle('active',active);step.hidden=!active;});
    document.querySelector('#sim-current').textContent=current;
    document.querySelectorAll('[data-sim-total]').forEach(el=>el.textContent=total);
    title.textContent=titles[current-1] || `Étape ${current}`;
    document.querySelector('#sim-progress-bar').style.width=`${current/total*100}%`;
    document.querySelector('.sim-progress').setAttribute('aria-valuenow',current);
    document.querySelector('.sim-progress').setAttribute('aria-valuemax',total);
    document.querySelector('#sim-prev').hidden=current===1;
    document.querySelector('#sim-next').hidden=current===total;
    document.querySelectorAll('.sim-v28-step-ribbon span').forEach((el,index)=>{if(index===current-1)el.setAttribute('aria-current','step');else el.removeAttribute('aria-current');});
    if(focus){title.focus({preventScroll:true});document.querySelector('.simulator-section').scrollIntoView({behavior:'smooth',block:'start'});}
    save();
  }
  compatibility();
  for(let step=1;step<current;step++)if(missing(step)){current=step;break;}
  form.addEventListener('submit',event=>event.preventDefault());
  form.addEventListener('change',()=>{update();save();});
  form.addEventListener('input',save);
  document.querySelector('#sim-next').addEventListener('click',()=>{
    if(missing(current)){showToast('Choisissez une option pour continuer.');steps[current-1].querySelector('input:not(:disabled)')?.focus();return;}
    current=Math.min(total,current+1);render(true);
  });
  document.querySelector('#sim-prev').addEventListener('click',()=>{current=Math.max(1,current-1);render(true);});
  document.querySelector('#sim-reset').addEventListener('click',()=>{form.reset();sources=[];current=1;P.remove('gaetanOrder');P.remove('ondeSimulator');history.replaceState(null,'',location.pathname);render(true);});
  function handoff(url) {
    update();
    if(!result.ready){showToast('Complétez les choix du projet avant de poursuivre.');return;}
    if(!form.reportValidity())return;
    if(!P.write('gaetanOrder',data())){showToast('Le navigateur bloque la sauvegarde. Utilisez « Copier mon estimation ».');return;}
    save();location.href=url;
  }
  document.querySelector('#prepare-order').addEventListener('click',()=>handoff('commande.html'));
  document.querySelector('#send-sim-email').addEventListener('click',()=>handoff('contact.html?source=simulateur#formulaire'));
  document.querySelector('#copy-sim-request').addEventListener('click',()=>copyRequest([P.summary(data()),`Nom : ${form.elements.clientName.value}`,`Email : ${form.elements.clientEmail.value}`,form.elements.message.value].join('\n')));
  render();
})();
