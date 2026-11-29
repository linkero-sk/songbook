(function () {
  var header = document.querySelector('.site-header');
  var toggle = document.querySelector('.nav-toggle');
  var backdrop = document.querySelector('.site-nav-backdrop');
  var nav = document.getElementById('site-nav');
  if (!header || !toggle || !nav) return;

  var labelOpen = toggle.getAttribute('data-label-open') || 'Otvoriť menu';
  var labelClose = toggle.getAttribute('data-label-close') || 'Zavriť menu';

  function setOpen(open) {
    header.classList.toggle('is-menu-open', open);
    toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
    toggle.setAttribute('aria-label', open ? labelClose : labelOpen);
    document.body.classList.toggle('nav-open', open);
    if (backdrop) {
      backdrop.classList.toggle('is-visible', open);
      backdrop.setAttribute('aria-hidden', open ? 'false' : 'true');
    }
  }

  toggle.addEventListener('click', function () {
    setOpen(!header.classList.contains('is-menu-open'));
  });

  if (backdrop) {
    backdrop.addEventListener('click', function () {
      setOpen(false);
    });
  }

  nav.querySelectorAll('a').forEach(function (link) {
    link.addEventListener('click', function () {
      setOpen(false);
    });
  });

  document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape') setOpen(false);
  });

  window.matchMedia('(min-width: 801px)').addEventListener('change', function (e) {
    if (e.matches) setOpen(false);
  });
})();

(function () {
  var btn = document.getElementById('scrollTopBtn');
  if (!btn) return;

  function toggleScrollTop() {
    btn.classList.toggle('is-visible', window.scrollY > 400);
  }

  window.addEventListener('scroll', toggleScrollTop, { passive: true });
  toggleScrollTop();

  btn.addEventListener('click', function () {
    window.scrollTo({ top: 0, behavior: 'smooth' });
  });
})();
