# AGENTS.md — Onde Digital

## Mission

Ce dépôt contient le site Onde Digital. Avant toute modification, auditer l'existant et distinguer :
1. les erreurs bloquantes ;
2. les incohérences visuelles ;
3. les améliorations non bloquantes.

Ne pas réécrire le site sans nécessité. Préférer des corrections minimales, ciblées et testables.

## Source de vérité

- Domaine public : https://ondesdigitales.com/
- Preview de recette : https://ondesdigitales.com/preview/
- Marque : Onde Digital
- Fondateur : Gaetan Legar
- Email officiel : contact@ondesdigitales.com (ne plus utiliser l'ancienne adresse contact@ondedigital.com)
- Projets clients réels : HYDREAUPRO, Eva Coaching & Sport Santé et Amandine MBeauty
- Les autres projets affichés comme modèles/démonstrateurs ne doivent jamais être présentés comme clients.
- Les prix de maintenance attendus sont : 69 €, 149 €, 249 € / mois.
- Repères commerciaux principaux :
  - Landing page : à partir de 490 €
  - Site Essentiel : à partir de 790 €
  - Site Performance : à partir de 1 290 €
  - Site dynamique : à partir de 1 800 €
  - E-commerce : à partir de 2 500 €

## Règles de travail

- Lire les fichiers concernés avant de modifier.
- Ne pas changer l'identité visuelle globale sans demande explicite.
- Ne pas modifier les mentions légales, CGV, SIREN/SIRET, adresse, TVA ou autres données juridiques sur simple supposition.
- Ne pas inventer un médiateur de la consommation.
- Ne pas remplacer les images par des visuels approximatifs si le fichier exact manque : signaler le problème.
- Conserver la compatibilité entre :
  - simulateur.html
  - simulator.js
  - project.js
  - commande.html
  - contact.html
  - request.js
  - api/validation.php
  - api/contact.php
- Conserver les valeurs techniques des champs de formulaire si le backend les valide.
- L'email officiel est `contact@ondesdigitales.com` ; ne pas réintroduire l'ancienne adresse `contact@ondedigital.com`.
- Pour chaque correction CSS, vérifier desktop, tablette et mobile.
- Ne pas modifier plusieurs zones sans rapport dans le même correctif.

## Vérifications obligatoires

Commencer par exécuter :

```bash
node tools/audit-site.mjs
```

Puis contrôler au minimum :

### HTML / navigation
- liens internes ;
- fichiers locaux référencés ;
- un seul H1 par page principale ;
- ancres importantes ;
- navigation cohérente ;
- page 404.

### Images
- aucune image cassée ;
- HYDREAUPRO affiche des visuels HYDREAUPRO ;
- Eva affiche des visuels Eva ;
- Amandine MBeauty affiche des visuels Amandine MBeauty ;
- Luxury Location affiche des visuels automobile ;
- AquaTherm affiche des visuels artisan/plomberie ;
- Valmont affiche des visuels cabinet/avocat ;
- Air Travel affiche des visuels voyage ;
- Plateforme Restauration ne doit afficher aucune voiture.

### Simulateur
- 7 étapes lisibles et alignées ;
- `05 SEO & options` ne déborde pas ;
- calculs cohérents ;
- maintenance 69 / 149 / 249 € ;
- navigation entre les étapes ;
- récapitulatif vers Contact/Commande.

### Contact
- validation HTML ;
- préremplissage depuis simulateur ;
- fallback email ;
- bouton de copie ;
- backend PHP si disponible ;
- ne jamais afficher une fausse confirmation d'envoi.

### SEO
- canonical sur `https://ondesdigitales.com/...` ;
- Open Graph cohérent ;
- JSON-LD valide ;
- robots.txt ;
- sitemap.xml ;
- aucun ancien `https://ondedigital.com/...`.

### Responsive
Si un navigateur automatisable est disponible, vérifier au minimum :
- 1440 px
- 1024 px
- 768 px
- 390 px

Rechercher :
- débordements horizontaux ;
- textes coupés ;
- boutons qui se chevauchent ;
- cartes non alignées ;
- sections avec trop d'espace vide ;
- images déformées ;
- menu mobile inutilisable.

## Preview en ligne

Si l'accès réseau est disponible, comparer le rendu local au preview :

https://ondesdigitales.com/preview/

Ne pas supposer que le preview est à jour : comparer les noms de fichiers, le HTML et les ressources réellement servies lorsque possible. En cas de différence, envisager cache navigateur/CDN/LiteSpeed avant de réécrire le code.

## Format du rapport

Avant de modifier quoi que ce soit, fournir :

### Bloquants
- problème
- fichier
- cause
- correction recommandée

### À corriger
- problème
- impact
- correction recommandée

### Validé
- éléments contrôlés avec succès

### Verdict
- prêt pour production ;
- prêt après corrections ;
- non prêt.

Si des corrections sont demandées, les appliquer ensuite une par une et relancer les vérifications.
