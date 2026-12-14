/*
 * ROVA Foundation – site script
 *
 * 1. loadImages()  fills <img data-img="..."> tags. Only the single-file build
 *                  uses this; the project folder uses normal src="images/..." paths.
 * 2. showView()    shows the page named in the URL hash (#home, #about, #work,
 *                  #outreach, #involve) and hides the others.
 * 3. setFavicon()  uses the logo as the browser-tab icon.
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
    window.scrollTo(0, 0);
  }

  function setFavicon() {
    var logo = document.getElementById('logo');
    if (!logo || !logo.src) { return; }
    var link = document.createElement('link');
    link.rel = 'icon';
    link.href = logo.src;
    document.head.appendChild(link);
  }

  document.addEventListener('DOMContentLoaded', function () {
    loadImages();
    showView();
    setFavicon();
  });
  window.addEventListener('hashchange', showView);
})();
