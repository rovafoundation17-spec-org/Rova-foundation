/*
 * ROVA Foundation – site script
 *
 * 1. loadImages()  fills <img data-img="..."> tags. Only the single-file build
 *                  uses this; the project folder uses normal src="images/..." paths.
 * 2. showView()    shows the page named in the URL hash (#home, #about, #work,
 *                  #outreach, #involve) and hides the others.
 * 3. setFavicon()  uses the logo as the browser-tab icon.
 * 5. initMenu()  opens and closes the phone menu.
 * 8. initVolunteer()  Volunteer page: emergency contact rules and the application form.
 * 7. initDonate()  Donate page: account tabs, copy buttons and the donation details form.
 * 6. initSlideshows()  fades the founders photos every 5 seconds.
 * 4. initCarousels()  makes the blog carousel work: arrow buttons, dots, snap scrolling.
 */
(function () {
  'use strict';

  var views = [].slice.call(document.querySelectorAll('.view'));
  var navLinks = [].slice.call(document.querySelectorAll('nav a'));

  function loadImages() {
    var data = window.ROVA_IMAGES;
    if (!data) { return; }
    [].forEach.call(document.querySelectorAll('img[data-img]'), function (img) {
      img.src = data[img.getAttribute('data-img')];
    });
  }

  function showView() {
    var id = (location.hash || '#home').slice(1);
    if (!/^[a-z]+$/.test(id) || !document.getElementById(id)) { id = 'home'; }

    views.forEach(function (view) {
      view.classList.toggle('on', view.id === id);
    });
    navLinks.forEach(function (link) {
      if (link.getAttribute('href') === '#' + id) {
        link.setAttribute('aria-current', 'page');
      } else {
        link.removeAttribute('aria-current');
      }
    });

    document.title = 'ROVA Foundation – ' + document.getElementById(id).dataset.title;
    closeMenu();
    window.scrollTo(0, 0);
    window.dispatchEvent(new Event('resize'));   // lets carousels re-measure after a page becomes visible
  }

  function setFavicon() {
    var logo = document.getElementById('logo');
    if (!logo || !logo.src) { return; }
    var link = document.createElement('link');
    link.rel = 'icon';
    link.href = logo.src;
    document.head.appendChild(link);
  }

  function closeMenu() {
    var bar = document.querySelector('.navbar');
    var btn = document.querySelector('.menu-btn');
    if (bar) { bar.classList.remove('open'); }
    if (btn) { btn.setAttribute('aria-expanded', 'false'); }
  }

  function initMenu() {
    var bar = document.querySelector('.navbar');
    var btn = document.querySelector('.menu-btn');
    if (!bar || !btn) { return; }
    btn.addEventListener('click', function () {
      var open = bar.classList.toggle('open');
      btn.setAttribute('aria-expanded', open ? 'true' : 'false');
    });
  }

  function initSlideshows() {
    var reduce = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    [].forEach.call(document.querySelectorAll('.story-photo'), function (box) {
      var slides = [].slice.call(box.querySelectorAll('.slide'));
      var index = 0;
      var paused = false;
      if (slides.length < 2 || reduce) { return; }

      box.addEventListener('mouseenter', function () { paused = true; });
      box.addEventListener('mouseleave', function () { paused = false; });

      setInterval(function () {
        // skip while the pointer is on the photo, the tab is hidden, or this page is not showing
        if (paused || document.hidden || !box.offsetParent) { return; }
        slides[index].classList.remove('on');
        slides[index].setAttribute('aria-hidden', 'true');
        index = (index + 1) % slides.length;
        slides[index].classList.add('on');
        slides[index].removeAttribute('aria-hidden');
      }, 5000);
    });
  }

  // Sends a form to a PHP script with fetch and shows the thank-you message when it works.
  // check(form) may return a problem message to show before anything is sent.
  function wireForm(form, endpoint, check) {
    var status = form.querySelector('.form-status');
    var thanks = form.parentNode.querySelector('.thanks');
    var started = Date.now();

    function fail(message) {
      status.textContent = message;
      status.hidden = false;
      status.focus();
    }

    form.addEventListener('submit', function (event) {
      event.preventDefault();
      status.hidden = true;
      var problem = check ? check(form) : '';
      if (problem) { return fail(problem); }

      var data = new FormData(form);
      data.set('elapsed', String(Date.now() - started));
      var button = form.querySelector('button[type="submit"]');
      var label = button.firstChild.textContent;
      button.disabled = true;
      button.firstChild.textContent = 'Sending... ';

      fetch(endpoint, { method: 'POST', body: data, headers: { Accept: 'application/json' } })
        .then(function (response) { return response.json(); })
        .then(function (result) {
          if (result.ok) {
            form.hidden = true;
            thanks.hidden = false;
            thanks.focus();
          } else {
            fail(result.message || 'Sorry, something went wrong. Please try again.');
          }
        })
        .catch(function () {
          fail('We could not send this just now. Please try again, or message us on WhatsApp +234 803 207 8912 (Nigeria) or +44 7383 362268 (international).');
        })
        .then(function () {
          button.disabled = false;
          button.firstChild.textContent = label;
        });
    });
  }

  function initDonate() {
    var tabs = [].slice.call(document.querySelectorAll('.tab'));
    tabs.forEach(function (tab) {
      tab.addEventListener('click', function () {
        tabs.forEach(function (other) {
          var on = other === tab;
          other.setAttribute('aria-selected', on ? 'true' : 'false');
          document.getElementById(other.getAttribute('aria-controls')).hidden = !on;
        });
      });
    });

    [].forEach.call(document.querySelectorAll('[data-copy]'), function (button) {
      button.addEventListener('click', function () {
        var text = button.getAttribute('data-copy');
        var label = button.textContent;
        function done() {
          button.textContent = 'Copied';
          setTimeout(function () { button.textContent = label; }, 1600);
        }
        if (navigator.clipboard && navigator.clipboard.writeText) {
          navigator.clipboard.writeText(text).then(done);
        } else {
          var box = document.createElement('textarea');
          box.value = text;
          document.body.appendChild(box);
          box.select();
          document.execCommand('copy');
          document.body.removeChild(box);
          done();
        }
      });
    });

    var form = document.getElementById('donation-form');
    if (!form) { return; }
    form.elements.date.max = new Date().toISOString().slice(0, 10);
    wireForm(form, 'js/submit.php', function () {
      var file = form.elements.receipt.files[0];
      if (!file) { return 'Please attach your transaction receipt.'; }
      if (['image/jpeg', 'image/png', 'application/pdf'].indexOf(file.type) === -1) { return 'The receipt must be a JPG, PNG or PDF file.'; }
      if (file.size > 5 * 1024 * 1024) { return 'The receipt file is too large. Please upload a smaller file (5 MB or less).'; }
      return '';
    });
  }

  function initVolunteer() {
    var form = document.getElementById('volunteer-form');
    if (!form) { return; }
    var roles = [].slice.call(form.querySelectorAll('input[name="roles[]"]'));
    var emergency = [form.elements.emergency_name, form.elements.emergency_phone];

    // The emergency contact is only required when an on-site role is ticked.
    function updateEmergency() {
      var onSite = roles.some(function (box) { return box.checked && box.hasAttribute('data-onsite'); });
      emergency.forEach(function (field) { field.required = onSite; });
    }
    roles.forEach(function (box) { box.addEventListener('change', updateEmergency); });
    updateEmergency();

    wireForm(form, 'js/volunteer.php', function () {
      return roles.some(function (box) { return box.checked; }) ? '' : 'Please choose at least one way you would like to volunteer.';
    });
  }

  function initCarousels() {
    var reduce = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    [].forEach.call(document.querySelectorAll('.carousel, .prog-track'), function (track) {
      var section = track.parentNode;
      var cards = [].slice.call(track.children);
      var prev = section.querySelector('.car-btn[data-dir="-1"]');
      var next = section.querySelector('.car-btn[data-dir="1"]');
      var dotsBox = section.querySelector('.car-dots');
      var dots = [];

      function step() {
        var gap = parseFloat(getComputedStyle(track).columnGap) || 0;
        return (cards[0].getBoundingClientRect().width + gap) || 1;
      }
      function goTo(left) {
        track.scrollTo({ left: left, behavior: reduce ? 'auto' : 'smooth' });
      }
      function update() {
        var atEnd = track.scrollLeft + track.clientWidth >= track.scrollWidth - 2;
        var index = atEnd ? cards.length - 1 : Math.round(track.scrollLeft / step());
        dots.forEach(function (dot, i) { dot.classList.toggle('on', i === index); });
        if (prev) { prev.disabled = track.scrollLeft <= 2; }
        if (next) { next.disabled = atEnd; }
      }

      (dotsBox ? cards : []).forEach(function (card, i) {
        var dot = document.createElement('button');
        dot.type = 'button';
        dot.setAttribute('aria-label', 'Go to post ' + (i + 1));
        dot.addEventListener('click', function () { goTo(i * step()); });
        dotsBox.appendChild(dot);
        dots.push(dot);
      });
      if (prev) { prev.addEventListener('click', function () { goTo(track.scrollLeft - step()); }); }
      if (next) { next.addEventListener('click', function () { goTo(track.scrollLeft + step()); }); }
      track.addEventListener('scroll', update, { passive: true });
      window.addEventListener('resize', update);
      update();
    });
  }

  document.addEventListener('DOMContentLoaded', function () {
    loadImages();
    showView();
    setFavicon();
    initCarousels();
    initMenu();
    initSlideshows();
    initDonate();
    initVolunteer();
  });
  window.addEventListener('hashchange', showView);
})();
