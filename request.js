(() => {
  const P=OndeProject;
  const params=new URLSearchParams(location.search);
  const order=P.normalizeOrder(P.read('gaetanOrder'));
  const client=document.querySelector('#order-client');
  if(client) {
    if(order) {
      client.classList.remove('empty-state');
      renderLines(client,[['Nom / entreprise',order.name || 'À compléter au contact'],['Email',order.email || 'À compléter au contact'],['Secteur',order.sector || 'Non précisé'],['Zone / marché',order.location || 'Non précisée']]);
      document.querySelector('#order-project').textContent=order.project;
      renderLines(document.querySelector('#order-lines'),[['Origine',P.originText(order.origin) || 'Simulateur'],[order.scopeLabel||'Pages',order.pages],['Conception',order.design],['Technologie',order.cms],['Fonctionnalités',order.features.join(', ')||'Socle inclus'],['Suivi',order.maintenance],['Objectif',order.message||'À compléter']]);
      document.querySelector('#order-range').textContent=order.range||'Sur étude';
      document.querySelector('#order-deposit').textContent=order.deposit||'À définir';
      const monthly=document.querySelector('#order-maintenance');monthly.hidden=!order.monthly;
      monthly.querySelector('strong').textContent=P.euro(order.monthly)+'/mois';
    } else {
      client.textContent='Aucune estimation exploitable. Vous pouvez décrire votre besoin directement ou démarrer une simulation.';
      document.querySelector('#finalize-order').href='contact.html#formulaire';
    }
    document.querySelector('#clear-order').addEventListener('click',()=>{P.remove('gaetanOrder');P.remove('ondeSimulator');location.reload();});
  }

  const form=document.querySelector('#contact-form');
  if(!form)return;
  const status=document.querySelector('#contact-status');
  const submit=form.querySelector('button[type="submit"]');
  const planSelect=form.elements.maintenance;
  const service=form.elements.service;
  const context=document.querySelector('#contact-context');
  const inherited=(['simulateur','commande'].includes(params.get('source')) && order) ? order : null;
  const plan=Object.hasOwn(P.plans,params.get('maintenance')) ? params.get('maintenance') : '';
  const sourceList=P.origin(location.search);
  let summary=inherited?P.summary(inherited):P.originText(sourceList);
  const route=location.search;
  const contextKey=JSON.stringify([summary,inherited?.name,inherited?.email,inherited?.message]);
  const draft=P.read('ondeContact');
  if(draft?.route===route && draft.contextKey===contextKey && P.record(draft.fields)) {
    for(const [key,value] of Object.entries(draft.fields))if(form.elements[key]&&key!=='companyFax')form.elements[key].value=P.clean(value,key==='message'?6000:300);
  } else if(inherited) {
    form.elements.name.value=inherited.name;
    form.elements.email.value=inherited.email;
    form.elements.message.value=inherited.message;
    service.value=inherited.project==='Refonte de site'
      ?'Refonte / amélioration'
      :inherited.project==='Site e-commerce'
        ?'E-commerce'
        :'Création de site';
    form.elements.budget.value='À définir ensemble';
  }
  if(plan) {
    service.value='Maintenance / correction';planSelect.value=plan;
    form.elements.stage.value='Site déjà en ligne';form.elements.budget.value='À définir ensemble';
  } else if(!inherited && params.has('service')) {
    const map={
      creation:'Création de site',
      site:'Création de site',
      performance:'Création de site',
      refonte:'Refonte / amélioration',
      ecommerce:'E-commerce',
      seo:'SEO / visibilité',
      visibilite:'SEO / visibilité',
      surmesure:'Fonctionnalité sur mesure',
      design:'Identité visuelle / communication',
      maintenance:'Maintenance / correction'
    };
    if(map[params.get('service')])service.value=map[params.get('service')];
  }
  function sync() {
    const maintenance=service.value==='Maintenance / correction';
    document.querySelector('#maintenance-field').hidden=!maintenance;
    planSelect.disabled=!maintenance;
    form.elements.website.required=maintenance;
    document.querySelector('#website-label').textContent=maintenance?'Adresse du site à maintenir *':'Site actuel';
    const selected=maintenance?P.plans[planSelect.value]:null;
    context.hidden=!summary&&!selected;
    context.textContent=[summary,selected?`Suivi ${selected.label} — ${P.euro(selected.monthly)}/mois, après vérification du site. Aucun abonnement n’est souscrit ici.`:''].filter(Boolean).join('\n\n');
  }
  const save=()=>{const fields={};for(const [key,value] of new FormData(form))if(key!=='companyFax')fields[key]=value;P.write('ondeContact',{route,contextKey,fields});};
  form.addEventListener('input',save);
  form.addEventListener('change',()=>{sync();save();});
  sync();
  const payload=()=>{
    const result={};for(const [key,value] of new FormData(form))result[key]=String(value).trim();
    result.summary=summary;
    result.origin=inherited?P.originText(inherited.origin):P.originText(sourceList);
    return result;
  };
  const requestText=()=>{
    const d=payload();const selected=P.plans[d.maintenance];
    return ['Bonjour Gaetan,','',`Nom / entreprise : ${d.name}`,`Email : ${d.email}`,`Téléphone : ${d.phone||'Non renseigné'}`,'',`Besoin : ${d.service}`,`Budget : ${d.budget}`,`État du projet : ${d.stage||'Non précisé'}`,`Délai souhaité : ${d.timeline||'Non précisé'}`,`Site actuel : ${d.website||'Non renseigné'}`,selected?`Formule de suivi souhaitée : ${selected.label} — ${P.euro(selected.monthly)}/mois`:'',summary,'','Description :',d.message].filter(line=>line!==undefined).join('\n');
  };
  function email() {
    if(!form.reportValidity())return;
    save();
    const text=requestText();
    const url=`mailto:contact@ondesdigitales.com?subject=${encodeURIComponent('Demande Ondes Digitales — '+service.value)}&body=${encodeURIComponent(text)}`;
    if(url.length>7500){status.textContent='Cette demande est longue : utilisez « Copier ma demande », puis collez-la dans un email à contact@ondesdigitales.com.';return;}
    location.href=url;
    status.textContent='Votre messagerie a été sollicitée. Vérifiez le message et envoyez-le depuis votre messagerie ; le site ne confirme aucun envoi.';
  }
  document.querySelector('#email-contact-request').addEventListener('click',email);
  document.querySelector('#copy-contact-request').addEventListener('click',async()=>{if(form.reportValidity())await copyRequest(requestText());});
  let token='';let connected=false;let busy=false;
  async function connect() {
    try {
      const response=await fetch('api/contact.php',{credentials:'same-origin',headers:{Accept:'application/json'},signal:AbortSignal.timeout(8000)});
      const data=await response.json();
      connected=response.ok&&data.ready===true&&typeof data.csrf==='string';
      token=connected?data.csrf:'';
    }catch {connected=false;}
    submit.textContent=connected?'Envoyer ma demande':'Préparer mon email';
    document.querySelector('#email-contact-request').hidden=!connected;
    document.querySelector('#contact-mode').textContent=connected?'Votre demande est enregistrée directement : une référence s’affiche dès sa réception.':'L’envoi direct est indisponible. Préparez votre email, puis envoyez-le depuis votre messagerie, ou copiez votre demande.';
  }
  connect();
  form.addEventListener('submit',async event=>{
    event.preventDefault();if(busy||!form.reportValidity())return;
    save();if(!connected){email();return;}
    busy=true;submit.disabled=true;form.setAttribute('aria-busy','true');status.classList.remove('is-success');status.textContent='Transmission en cours…';
    try {
      const response=await fetch('api/contact.php',{method:'POST',credentials:'same-origin',headers:{'Content-Type':'application/json',Accept:'application/json','X-CSRF-Token':token},body:JSON.stringify(payload()),signal:AbortSignal.timeout(15000)});
      const result=await response.json();
      if(!response.ok||result.ok!==true)throw new Error(response.status===422?'Vérifiez les champs de votre demande.':response.status===429?'Trop de tentatives. Réessayez plus tard ou utilisez votre messagerie.':'La transmission n’a pas été confirmée. Votre saisie est conservée ; vous pouvez utiliser votre messagerie ou copier la demande.');
      const ref=typeof result.ref==='string'&&/^OD-\d{4}-\d{4,}$/.test(result.ref)?result.ref:'';
      status.textContent=`Votre demande est bien enregistrée${ref?` sous la référence ${ref}`:''}. ${result.ack===true?'Un email de confirmation vient de vous être envoyé. ':''}Je reviens vers vous pour préciser la suite : rien n’est dû tant que vous n’avez pas accepté de devis.`;
      status.classList.add('is-success');form.reset();sync();
      P.remove('ondeContact');P.remove('gaetanOrder');P.remove('ondeSimulator');
    }catch(error){status.textContent=error.name==='TimeoutError'?'Le serveur n’a pas confirmé la transmission à temps. Votre saisie est conservée ; vérifiez avant de renouveler l’envoi.':error instanceof SyntaxError?'La réponse du serveur ne permet pas de confirmer l’envoi. Votre saisie est conservée ; utilisez la messagerie ou copiez la demande.':error.message==='Failed to fetch'?'Connexion interrompue. Votre saisie est conservée ; utilisez la messagerie ou copiez la demande.':error.message;}
    finally{busy=false;submit.disabled=false;form.removeAttribute('aria-busy');}
  });
})();
