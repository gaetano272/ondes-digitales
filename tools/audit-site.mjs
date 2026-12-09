#!/usr/bin/env node
import fs from "node:fs";
import path from "node:path";
import { execFileSync } from "node:child_process";

const root = process.cwd();
const failures = [];
const warnings = [];
const passes = [];

const expectedFiles = [
  "index.html",
  "services.html",
  "modeles.html",
  "realisations.html",
  "maintenance.html",
  "simulateur.html",
  "contact.html",
  "a-propos.html",
  "commande.html",
  "mentions-legales.html",
  "politique-confidentialite.html",
  "cgv.html",
  "404.html",
  "style.css",
  "app.js",
  "project.js",
  "simulator.js",
  "request.js",
  "robots.txt",
  "sitemap.xml",
  "site.webmanifest",
];

const exists = p => fs.existsSync(path.join(root, p));
const read = p => fs.readFileSync(path.join(root, p), "utf8");

for (const file of expectedFiles) {
  if (!exists(file)) failures.push(`Fichier attendu absent : ${file}`);
}
if (!failures.length) passes.push("Fichiers principaux présents.");

const htmlFiles = fs.readdirSync(root).filter(f => f.endsWith(".html"));
const localRefs = new Set();

function isLocalRef(ref) {
  return ref &&
    !ref.startsWith("#") &&
    !/^(https?:|mailto:|tel:|javascript:|data:|blob:)/i.test(ref);
}

for (const file of htmlFiles) {
  const text = read(file);

  const h1Count = (text.match(/<h1\b/gi) || []).length;
  if (file !== "404.html" && h1Count !== 1) {
    warnings.push(`${file} : ${h1Count} H1 détecté(s).`);
  }

  const refRegex = /\b(?:src|href)=["']([^"']+)["']/gi;
  for (const match of text.matchAll(refRegex)) {
    let ref = match[1].trim();
    if (!isLocalRef(ref)) continue;

    ref = ref.split("#")[0].split("?")[0];
    if (!ref || ref === "/") continue;
    if (ref.startsWith("./")) ref = ref.slice(2);

    localRefs.add(`${file}|||${ref}`);
  }

  const ldRegex = /<script[^>]+type=["']application\/ld\+json["'][^>]*>([\s\S]*?)<\/script>/gi;
  for (const m of text.matchAll(ldRegex)) {
    try {
      JSON.parse(m[1]);
    } catch (e) {
      failures.push(`${file} : JSON-LD invalide (${e.message}).`);
    }
  }
}

for (const item of localRefs) {
  const [source, ref] = item.split("|||");

  let decoded;
  try {
    decoded = decodeURIComponent(ref);
  } catch {
    warnings.push(`${source} : URL locale non décodable : ${ref}`);
    continue;
  }

  // Les URLs absolues locales commençant par / ne sont pas résolues
  // comme fichiers relatifs à la racine du projet.
  if (decoded.startsWith("/")) continue;

  const full = path.join(root, decoded);
  if (!fs.existsSync(full)) {
    failures.push(`${source} référence un fichier absent : ${ref}`);
  }
}

if (![...localRefs].some(x => x.includes("assets/"))) {
  warnings.push("Aucune ressource assets détectée dans les pages.");
} else {
  passes.push("Références locales HTML analysées.");
}

/*
 * Recherche de l'ancien domaine uniquement dans les fichiers réels du site.
 * On ignore volontairement AGENTS.md, PROMPT-CODEX-AUDIT.txt et tools/,
 * car les règles d'audit citent elles-mêmes l'ancien domaine.
 */
const rootSourceExtensions = new Set([
  ".html", ".js", ".css", ".xml", ".json", ".webmanifest", ".php"
]);

function sourceFilesToScan() {
  const files = [];

  for (const ent of fs.readdirSync(root, { withFileTypes: true })) {
    if (!ent.isFile()) continue;
    const ext = path.extname(ent.name).toLowerCase();
    if (rootSourceExtensions.has(ext) || ent.name === ".htaccess") {
      files.push(path.join(root, ent.name));
    }
  }

  const apiDir = path.join(root, "api");
  if (fs.existsSync(apiDir) && fs.statSync(apiDir).isDirectory()) {
    for (const ent of fs.readdirSync(apiDir, { withFileTypes: true })) {
      if (ent.isFile() && path.extname(ent.name).toLowerCase() === ".php") {
        files.push(path.join(apiDir, ent.name));
      }
    }
  }

  return files;
}

for (const full of sourceFilesToScan()) {
  let text;
  try {
    text = fs.readFileSync(full, "utf8");
  } catch {
    continue;
  }

  if (text.includes("https://ondedigital.com")) {
    failures.push(`Ancien domaine absolu détecté : ${path.relative(root, full)}`);
  }
}

const combined = htmlFiles.map(f => read(f)).join("\n");

if (!combined.includes("contact@ondesdigitales.com")) {
  warnings.push("Adresse email officielle contact@ondesdigitales.com non détectée dans les HTML.");
}

if (combined.includes("contact@ondedigital.com")) {
  failures.push("Ancienne adresse email contact@ondedigital.com encore présente dans les HTML.");
}

if (exists("maintenance.html")) {
  const m = read("maintenance.html");
  for (const price of ["69 €", "149 €", "249 €"]) {
    if (!m.includes(price)) failures.push(`Maintenance : tarif ${price} absent.`);
  }
}

if (exists("simulateur.html")) {
  const s = read("simulateur.html");

  for (const label of ["01", "02", "03", "04", "05", "06", "07"]) {
    if (!s.includes(label)) warnings.push(`Simulateur : étape ${label} non repérée.`);
  }

  if (!/SEO\s*&(?:amp;)?\s*options?/i.test(s)) {
    warnings.push("Simulateur : libellé SEO & options non repéré.");
  }
}

const imageExpectations = [
  ["HYDREAUPRO", "assets/modeles/hydreaupro"],
  ["Eva", "assets/modeles/eva-sport-sante"],
  ["Luxury", "assets/modeles/luxury-location-v3"],
  ["AquaTherm", "assets/modeles/aquatherm-pro"],
  ["Valmont", "assets/modeles/valmont-avocats"],
  ["Air Travel", "assets/modeles/air-travel-prive"],
  ["Restauration", "assets/modeles/plateforme-restauration"],
];

for (const [label, dir] of imageExpectations) {
  const full = path.join(root, dir);
  if (!fs.existsSync(full) || !fs.statSync(full).isDirectory()) {
    failures.push(`${label} : dossier d'images absent (${dir}/).`);
  }
}

for (const js of ["app.js", "project.js", "simulator.js", "request.js"]) {
  if (!exists(js)) continue;

  try {
    execFileSync(process.execPath, ["--check", path.join(root, js)], {
      stdio: "pipe"
    });
  } catch {
    failures.push(`${js} : erreur de syntaxe JavaScript.`);
  }
}
passes.push("Contrôle syntaxique JavaScript exécuté.");

if (exists("robots.txt")) {
  const robots = read("robots.txt");
  if (!robots.includes("https://ondesdigitales.com/sitemap.xml")) {
    failures.push("robots.txt : URL sitemap incorrecte ou absente.");
  }
}

if (exists("sitemap.xml")) {
  const sitemap = read("sitemap.xml");

  if (sitemap.includes("https://ondedigital.com")) {
    failures.push("sitemap.xml contient encore l'ancien domaine.");
  }

  if (!sitemap.includes("https://ondesdigitales.com")) {
    failures.push("sitemap.xml ne contient pas le domaine officiel ondesdigitales.com.");
  }
}

console.log("\n=== AUDIT ONDE DIGITAL ===\n");

console.log("BLOQUANTS / ERREURS");
if (failures.length) {
  failures.forEach(x => console.log(`- ${x}`));
} else {
  console.log("- Aucun contrôle automatique bloquant détecté.");
}

console.log("\nAVERTISSEMENTS");
if (warnings.length) {
  warnings.forEach(x => console.log(`- ${x}`));
} else {
  console.log("- Aucun avertissement automatique.");
}

console.log("\nVALIDÉ");
passes.forEach(x => console.log(`- ${x}`));
console.log(`- ${htmlFiles.length} page(s) HTML analysée(s).`);
console.log(`- ${localRefs.size} référence(s) locale(s) contrôlée(s).`);

console.log("\nVERDICT AUTOMATIQUE");
if (failures.length) {
  console.log(`NON PRÊT : ${failures.length} erreur(s) à corriger.`);
  process.exitCode = 1;
} else {
  console.log("Aucun blocage statique détecté. Poursuivre par la recette visuelle et fonctionnelle.");
}
