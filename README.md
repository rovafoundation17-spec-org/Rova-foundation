# ROVA Foundation website

A five-page website (Home, About, Our Work, Outreach, Get Involved) in plain HTML, CSS and JavaScript.
No frameworks and no build tools are needed to edit it.

## Folder layout

    index.html        all five pages; each page is one <div class="view"> block
    css/styles.css    all styling, in numbered sections; brand colours are at the top
    js/main.js        switches pages using the #hash in the address (#about, #work ...)
    images/           the logo and all photos
    build.py          optional: bundles everything into one file (dist/rova-foundation.html)
    dist/             the bundled single-file version

## Common edits

- Change text: open index.html and search for the sentence.
- Change colours: edit the variables in section 1 of css/styles.css.
- Swap a photo: replace the file in images/ and keep the same file name (4:3 landscape works best).
- Add a gallery photo: copy one <figure class="pic"> block inside <div class="gal"> in the Outreach page.
- Add a blog story: copy one <article class="post"> block on the Blog page and one <a class="post-card"> block in the home page carousel.
- Contact details: Get Involved page, "Contact" section.

## Donate page and submit.php

The Donate page has the bank details (edit them in index.html, search "panel-ng") and a form. The form is
handled by js/submit.php, which emails the details and the receipt to the addresses listed at the top of that file.
It needs PHP on the host, and `upload_max_filesize` and `post_max_size` of at least 6M. It lives in the js folder
so the existing deploy (.github/workflows/deploy.yml) uploads it with the other site files.

## Volunteer page and js/volunteer.php

The Volunteer page has the application form, handled by js/volunteer.php. Both forms share js/form-common.php,
where the email addresses that receive them are set.

## Notes

- The photos currently in the site are Unsplash stock images. Replace them with photos from the
  4 December 2026 outreach, and add a portrait of Chief and Mrs. Ajayi on the About page.
- Fonts (Fraunces, Instrument Sans, Montserrat) load from Google Fonts.
