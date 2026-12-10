/* Shared project data. Prices come from the existing simulator inputs. */
(function (root) {
  'use strict';
  const euro = value => new Intl.NumberFormat('fr-FR', {style:'currency',currency:'EUR',maximumFractionDigits:0}).format(value);
  const clean = (value, max = 300) => typeof value === 'string' ? value.trim().slice(0, max) : '';
  const record = value => value && typeof value === 'object' && !Array.isArray(value);
  const plans = {essential:{label:'Essentielle',monthly:69},serenity:{label:'Sérénité',monthly:149},complete:{label:'Complète',monthly:249}};
  const models = {'luxury-location-v3':'Luxury Location V3',aquatherm:'AquaTherm (plombier chauffagiste)',valmont:'Valmont Avocats','air-travel':'Air Travel Privé','atelier-vasseur':'Atelier Vasseur (peintre-décorateur)','brasserie-tessier':'Brasserie Tessier','maison-berthelot':'Maison Berthelot (boulangerie)','maison-duchemin':'Maison Duchemin (boucherie)','cabinet-valois':'Cabinet Valois (kiné et ostéopathe)',artisan:'Artisan',consultant:'Consultant',restaurant:'Restaurant',boutique:'Boutique',association:'Association',servicepro:'Service professionnel'};
  const inspirations = {hydreaupro:'HYDREAUPRO',eva:'Eva Coaching & Sport Santé',amandine:'Amandine MBeauty',luxurylocation:'LuxuryLocation'};
  function origin(search) {
    const params = new URLSearchParams(search);
    return ['modele','inspiration'].flatMap(kind => {
      const id = clean(params.get(kind),80);
      if (!id) return [];
      const map = kind === 'modele' ? models : inspirations;
      // Modèles ajoutés depuis l’espace admin : leur nom accompagne le lien (?nom=).
      const named = kind === 'modele' ? clean(params.get('nom'),80) : '';
      return [{kind,id,label: Object.hasOwn(map,id) ? map[id] : named || `Référence à préciser (${id})`}];
    });
  }
  const originText = sources => Array.isArray(sources) ? sources.filter(record).map(s => `${s.kind === 'modele' ? 'Modèle de démonstration' : 'Projet de référence'} : ${clean(s.label)}`).join(' · ') : '';
  function estimate({project,design,cms,scope,features=[],maintenance}) {
    const monthly = Number(maintenance?.monthly || 0);
    if (!project || !design || !cms || !scope || !maintenance) return {ready:false,monthly};
    if (project.value === 'unknown') return {ready:true,custom:true,monthly};
    const base = Number(project.base || 0);
    let calculated = (base + Number(design.price || 0) + Number(cms.price || 0) + Number(scope.price || 0) + features.reduce((sum,f)=>sum+Number(f.price || 0),0)) * Number(design.multiplier || 1) * Number(cms.multiplier || 1);
    let minimum = Math.max(Number(project.marketMin || 0),Number(cms.cmsMin || 0),base+Number(design.designMin || 0));
    if(project.value === 'static' && Number(scope.value) >= 5) {
      minimum=Math.max(minimum,1290);
      calculated=Math.max(calculated,1290);
    }
    if(project.value === 'dynamic') {
      minimum=Math.max(minimum,1800);
      calculated=Math.max(calculated,1800);
    }
    if(project.value === 'ecommerce') {
      calculated = Math.max(calculated,2500);
      if(Number(scope.value)>500) {minimum=Math.max(minimum,8000);calculated=Math.max(calculated,8000);}
      if(cms.value==='prestashop')calculated=Math.max(calculated,3000);
    }
    if(project.value==='dynamic' || cms.value==='webflow')calculated=Math.max(calculated,1500);
    const round10 = n => Math.round(n/10)*10;
    const low=round10(Math.max(minimum,calculated*.88));
    const high=round10(Math.max(low+200,calculated*1.22));
    // Exactly 50% of the upper estimate, not rounded to another ten euros.
    return {ready:true,low,high,deposit:high*.5,monthly};
  }
  function normalizeOrder(data) {
    if(!record(data) || !clean(data.project)) return null;
    const result={};
    for(const key of ['project','design','cms','pages','scopeLabel','maintenance','range','deposit','name','email','sector','location'])result[key]=clean(data[key]);
    result.message=clean(data.message,6000);
    result.features=Array.isArray(data.features)?data.features.filter(v=>typeof v==='string').slice(0,20).map(v=>clean(v)):[];
    result.monthly=[0,69,149,249].includes(data.monthly)?data.monthly:0;
    result.origin=Array.isArray(data.origin)?data.origin.filter(record).slice(0,2).map(s=>({kind:s.kind==='modele'?'modele':'inspiration',id:clean(s.id,80),label:clean(s.label)})):[];
    return result;
  }
  function read(key) {
    try {
      const raw = sessionStorage.getItem(key);
      if(raw){const envelope=JSON.parse(raw);if(record(envelope)&&envelope.expires>Date.now()&&record(envelope.data))return envelope.data;sessionStorage.removeItem(key);}
      if(key==='gaetanOrder') {
        const legacy=localStorage.getItem(key);
        if(legacy){localStorage.removeItem(key);const data=normalizeOrder(JSON.parse(legacy));if(data)write(key,data);return data;}
      }
    } catch { /* Blocked storage or damaged JSON must not break navigation. */ }
    return null;
  }
  function write(key,data) {try {sessionStorage.setItem(key,JSON.stringify({expires:Date.now()+86400000,data}));return true;}catch{return false;}}
  function remove(key) {try{sessionStorage.removeItem(key);localStorage.removeItem(key);}catch{}}
  function summary(data) {
    return [originText(data.origin),`Projet : ${data.project}`,`Conception : ${data.design || 'À définir'}`,`Technologie : ${data.cms || 'À définir'}`,`${data.scopeLabel || 'Pages'} : ${data.pages || 'À définir'}`,`Options : ${data.features?.join(', ') || 'Socle uniquement'}`,`Maintenance : ${data.maintenance || 'À définir'}${data.monthly?' — '+euro(data.monthly)+'/mois':''}`,`Estimation indicative, hors services tiers : ${data.range || 'Sur étude'}`,`Acompte indicatif (50 % de la borne haute) : ${data.deposit || 'À définir'}`,`Secteur : ${data.sector || 'Non précisé'}`,`Zone / marché : ${data.location || 'Non précisé'}`].filter(Boolean).join('\n');
  }
  const api={euro,clean,record,plans,origin,originText,estimate,normalizeOrder,read,write,remove,summary};
  if(typeof module==='object'&&module.exports)module.exports=api;else root.OndeProject=api;
})(globalThis);
