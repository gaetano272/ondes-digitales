
const $ = (selector, context = document) => context.querySelector(selector);
const $$ = (selector, context = document) => [...context.querySelectorAll(selector)];

$$("[data-current-year]").forEach(el => el.textContent = new Date().getFullYear());

const menuToggle = $(".menu-toggle");
const mainNav = $(".main-nav");
if (menuToggle && mainNav) {
  const closeMenu = () => {
    mainNav.classList.remove("open");
    menuToggle.classList.remove("active");
    menuToggle.setAttribute("aria-expanded", "false");
    menuToggle.setAttribute("aria-label", "Ouvrir le menu");
    document.body.classList.remove("menu-open");
  };

  menuToggle.addEventListener("click", () => {
    const open = mainNav.classList.toggle("open");
    menuToggle.classList.toggle("active", open);
    menuToggle.setAttribute("aria-expanded", String(open));
    menuToggle.setAttribute("aria-label", open ? "Fermer le menu" : "Ouvrir le menu");
    document.body.classList.toggle("menu-open", open);
  });
  $$("a", mainNav).forEach(link => link.addEventListener("click", closeMenu));
  document.addEventListener("keydown", event => {
    if (event.key === "Escape" && mainNav.classList.contains("open")) { closeMenu(); menuToggle.focus(); }
  });
  document.addEventListener("click", event => { if (!event.target.closest(".header-inner")) closeMenu(); });
  document.addEventListener("focusin", event => { if (!event.target.closest(".header-inner")) closeMenu(); });
  window.addEventListener("resize", () => {
    if (window.innerWidth > 1120) closeMenu();
  });
}

const toast = $("#toast");
function showToast(message) {
  if (!toast) return;
  toast.textContent = message;
  toast.classList.add("show");
  clearTimeout(showToast.timer);
  showToast.timer = setTimeout(() => toast.classList.remove("show"), 3200);
}

$$("[data-demo-toast]").forEach(btn => btn.addEventListener("click", () => showToast(btn.dataset.demoToast)));

const prefersReducedMotion = window.matchMedia?.("(prefers-reduced-motion: reduce)").matches === true;
const revealObserver = !prefersReducedMotion && "IntersectionObserver" in window ? new IntersectionObserver(entries => {
  entries.forEach(entry => {
    if (entry.isIntersecting) {
      entry.target.classList.add("visible");
      revealObserver.unobserve(entry.target);
    }
  });
}, { threshold: .12 }) : null;

document.documentElement.classList.add("js-ready");
$$(".reveal").forEach(el => revealObserver ? revealObserver.observe(el) : el.classList.add("visible"));

$$("[data-project-carousel]").forEach(carousel => {
  const slides = $$(".v3-project-slide", carousel);
  const dots = $$(".v3-carousel-dots button", carousel);
  const previousButton = $(".v3-carousel-prev", carousel);
  const nextButton = $(".v3-carousel-next", carousel);
  const projectLink = $(".v3-project-site-link", carousel);

  if (slides.length < 2 || !previousButton || !nextButton) return;

  let currentSlide = 0;
  let touchStartX = 0;
  let swipeHandled = false;

  // Les images cachées du carrousel ne sont chargées qu'à la première
  // interaction (survol, toucher, clavier) : la page s'affiche plus vite.
  const loadDeferredSlides = () => {
    slides.forEach(slide => {
      if (slide.dataset.src) {
        slide.src = slide.dataset.src;
        slide.removeAttribute("data-src");
      }
    });
  };

  ["pointerenter", "touchstart", "focusin"].forEach(type => {
    carousel.addEventListener(type, loadDeferredSlides, { once: true, passive: true });
  });

  const showSlide = index => {
    if (index !== 0) loadDeferredSlides();
    currentSlide = (index + slides.length) % slides.length;

    slides.forEach((slide, slideIndex) => {
      const active = slideIndex === currentSlide;
      slide.classList.toggle("is-active", active);
      slide.setAttribute("aria-hidden", String(!active));
    });

    dots.forEach((dot, dotIndex) => {
      const active = dotIndex === currentSlide;
      dot.classList.toggle("is-active", active);

      if (active) {
        dot.setAttribute("aria-current", "true");
      } else {
        dot.removeAttribute("aria-current");
      }
    });
  };

  previousButton.addEventListener("click", () => showSlide(currentSlide - 1));
  nextButton.addEventListener("click", () => showSlide(currentSlide + 1));

  dots.forEach((dot, dotIndex) => {
    dot.addEventListener("click", () => showSlide(dotIndex));
  });

  carousel.addEventListener("touchstart", event => {
    touchStartX = event.changedTouches[0].clientX;
  }, { passive: true });

  carousel.addEventListener("touchend", event => {
    const distance = event.changedTouches[0].clientX - touchStartX;

    if (Math.abs(distance) < 45) return;

    swipeHandled = true;
    showSlide(currentSlide + (distance < 0 ? 1 : -1));
    setTimeout(() => {
      swipeHandled = false;
    }, 0);
  }, { passive: true });

  projectLink?.addEventListener("click", event => {
    if (swipeHandled) event.preventDefault();
  });

  showSlide(0);
});

$$('[data-projects-slider]').forEach(slider => {
  const track = $('[data-projects-track]', slider);
  const viewport = $('[data-projects-viewport]', slider);
  const cards = track ? $$('.v3-project-card', track) : [];
  const previousButton = $('[data-projects-prev]', slider);
  const nextButton = $('[data-projects-next]', slider);
  const status = $('[data-projects-status]', slider);

  if (!track || !viewport || !cards.length || !previousButton || !nextButton) return;

  let currentProject = 0;
  let resizeFrame = 0;

  const visibleProjects = () => {
    if (window.matchMedia('(max-width: 650px)').matches) return 1;
    if (window.matchMedia('(max-width: 980px)').matches) return 2;
    return 3;
  };

  const updateProjects = () => {
    const visible = visibleProjects();
    const lastPosition = Math.max(0, cards.length - visible);
    currentProject = Math.min(currentProject, lastPosition);

    const gap = parseFloat(getComputedStyle(track).columnGap) || 0;
    const cardWidth = cards[0].getBoundingClientRect().width;
    track.style.transform = `translate3d(-${currentProject * (cardWidth + gap)}px, 0, 0)`;

    previousButton.disabled = currentProject === 0;
    nextButton.disabled = currentProject === lastPosition;

    // Tous les projets tiennent à l'écran : flèches et compteur inutiles.
    slider.classList.toggle('is-static', cards.length <= visible);

    cards.forEach((card, index) => {
      const isVisible = index >= currentProject && index < currentProject + visible;
      card.toggleAttribute('inert', !isVisible);
      card.setAttribute('aria-hidden', String(!isVisible));
    });

    if (status) {
      const first = cards.length ? currentProject + 1 : 0;
      const last = Math.min(currentProject + visible, cards.length);
      status.textContent = first === last
        ? `${first} / ${cards.length} projets`
        : `${first}–${last} / ${cards.length} projets`;
    }
  };

  previousButton.addEventListener('click', () => {
    currentProject = Math.max(0, currentProject - 1);
    updateProjects();
  });

  nextButton.addEventListener('click', () => {
    currentProject = Math.min(cards.length - visibleProjects(), currentProject + 1);
    updateProjects();
  });

  viewport.addEventListener('keydown', event => {
    if (event.key === 'ArrowLeft') previousButton.click();
    if (event.key === 'ArrowRight') nextButton.click();
  });

  window.addEventListener('resize', () => {
    cancelAnimationFrame(resizeFrame);
    resizeFrame = requestAnimationFrame(updateProjects);
  });

  updateProjects();
});

const filterGroup = $("[data-filter-group]");
if (filterGroup) {
  const buttons = $$("button", filterGroup);
  const cards = $$(".catalog-card");
  buttons.forEach(button => {
    button.setAttribute("aria-pressed", String(button.classList.contains("active")));
    button.addEventListener("click", () => {
      buttons.forEach(btn => {
        const active = btn === button;
        btn.classList.toggle("active", active);
        btn.setAttribute("aria-pressed", String(active));
      });
      const filter = button.dataset.filter;
      cards.forEach(card => {
        const categories = (card.dataset.category || "").split(" ").filter(Boolean);
        const matches = filter === "all" || categories.includes(filter);
        card.hidden = !matches;
      });
    });
  });
}


// Text-only rendering: all stored data and URL parameters remain inert text.
function renderLines(container, lines) {
  const fragment=document.createDocumentFragment();
  lines.forEach(([label,value])=>{
    const row=document.createElement('div');
    const key=document.createElement('span');const content=document.createElement('strong');
    key.textContent=label;content.textContent=value || 'À définir';
    row.append(key,content);fragment.append(row);
  });
  container.replaceChildren(fragment);
}

async function copyRequest(text) {
  try {await navigator.clipboard.writeText(text);showToast('Votre demande a été copiée.');return true;} catch {}
  const helper=document.createElement('textarea');helper.value=text;
  helper.setAttribute('aria-label','Demande à copier manuellement');helper.className='copy-fallback';
  const previous=document.activeElement;
  document.body.append(helper);helper.focus();helper.select();
  let copied=false;try{copied=document.execCommand('copy')===true;}catch{}
  if(copied){helper.remove();previous?.focus();showToast('Votre demande a été copiée.');return true;}
  showToast('Copie automatique indisponible. Sélectionnez le texte affiché pour le copier.');
  helper.addEventListener('keydown',event=>{if(event.key==='Escape'){helper.remove();previous?.focus();}});
  return false;
}

// One gallery behaviour for model cards and delivered client projects.
$$('.models-pro-showcase, [data-case-gallery]').forEach(gallery=>{
  const main=$('[data-gallery-main], [data-case-main]',gallery);
  const buttons=$$('[data-gallery-src], [data-case-src]',gallery);
  if(!main||!buttons.length)return;
  buttons.forEach((button,index)=>{
    button.setAttribute('aria-pressed',String(button.classList.contains('is-active')));
    button.addEventListener('click',()=>{
      main.src=button.dataset.gallerySrc||button.dataset.caseSrc;
      main.alt=button.dataset.galleryAlt||button.dataset.caseAlt||'';
      buttons.forEach(item=>{item.classList.toggle('is-active',item===button);item.setAttribute('aria-pressed',String(item===button));});
    });
    button.addEventListener('keydown',event=>{
      if(!['ArrowLeft','ArrowRight','Home','End'].includes(event.key))return;
      event.preventDefault();
      const target=event.key==='Home'?0:event.key==='End'?buttons.length-1:(index+(event.key==='ArrowRight'?1:-1)+buttons.length)%buttons.length;
      buttons[target].focus();buttons[target].click();
    });
  });
});
const modelFilters=$('[data-model-filter-group]');
if(modelFilters){
  const buttons=$$('button',modelFilters);const cards=$$('[data-model-category]');
  buttons.forEach(button=>{
    button.setAttribute('aria-pressed',String(button.classList.contains('active')));
    button.addEventListener('click',()=>{
      buttons.forEach(item=>{item.classList.toggle('active',item===button);item.setAttribute('aria-pressed',String(item===button));});
      cards.forEach(card=>{const categories=(card.dataset.modelCategory||'').split(' ').filter(Boolean);card.hidden=button.dataset.modelFilter!=='all'&&!categories.includes(button.dataset.modelFilter);});
    });
  });
}
