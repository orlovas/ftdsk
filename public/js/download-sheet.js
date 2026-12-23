/*
 * ftdsk: vienos nuotraukos peržiūros valdikliai. Telefone du atsisiuntimai slepiami po „Atsisiųsti“ ir iškyla lapu iš
 * apačios. Lapas – tos pačios nuorodos, ne kopijos: photo.js, pin.js ir leidimai veikia kaip buvę, o be šio failo
 * nuorodos tiesiog matomos apatinėje juostoje. Kompiuteryje lapo nėra (ftdsk.css).
 */
(function () {
    'use strict';

    var chrome = document.querySelector('.viewer__chrome');
    var opener = document.getElementById('viewer-get');
    var sheet = document.getElementById('viewer-downloads');
    var cancel = document.getElementById('viewer-cancel');
    var backdrop = document.getElementById('viewer-backdrop');
    var configElement = document.getElementById('viewer-config');

    if (!chrome || !opener || !sheet || !configElement || !window.matchMedia) {
        return;
    }

    // Tas pats sakinys kaip kompiuterio išdėstymo ftdsk.css: ten lapo nėra.
    var desktop = window.matchMedia('(min-width: 1000px) and (not ((orientation: landscape) and (max-height: 500px)))');

    // Lapui pajudėjus po pirštu atsiduria kita nuoroda: antras dvigubo bakstelėjimo smūgis nieko nedaro.
    var quietMs = JSON.parse(configElement.textContent).sheet_quiet_ms;
    var movedAt = 0;

    function isOpen() {
        return chrome.classList.contains('viewer__chrome--open');
    }

    function set(open) {
        movedAt = Date.now();
        chrome.classList.toggle('viewer__chrome--open', open);
        opener.setAttribute('aria-expanded', String(open));
        backdrop.hidden = !open;

        // Kol lapas atidarytas, likę valdikliai nepasiekiami nei pirštu, nei klaviatūra.
        Array.prototype.forEach.call(chrome.children, function (child) {
            if (child !== sheet && child !== backdrop) {
                child.inert = open;
            }
        });

        if (open) {
            sheet.setAttribute('role', 'dialog');
            sheet.setAttribute('aria-modal', 'true');
            sheet.setAttribute('aria-label', opener.textContent);
            sheet.querySelector('a').focus();
        } else {
            sheet.removeAttribute('role');
            sheet.removeAttribute('aria-modal');
            sheet.removeAttribute('aria-label');
        }
    }

    function close() {
        if (!isOpen()) {
            return;
        }

        set(false);
        opener.focus();
    }

    // Kita eilutė, „Atšaukti“, bakstelėjimas šalia ir Esc dar ir nutraukia originalo ruošimą.
    function dismiss() {
        if (window.ftdskPhoto) {
            window.ftdskPhoto.stop();
        }

        close();
    }

    chrome.classList.add('viewer__chrome--sheet');
    opener.hidden = false;
    cancel.hidden = false;
    opener.addEventListener('click', function () { set(true); });
    cancel.addEventListener('click', dismiss);
    backdrop.addEventListener('click', dismiss);

    document.addEventListener('keydown', function (event) {
        // Atidarytas langas (el. paštas, PIN) klavišus pasilieka sau.
        if (event.key === 'Escape' && isOpen() && !document.querySelector('dialog[open]')) {
            event.preventDefault();
            dismiss();
        }
    });

    // PIN reikalaujančią nuorodą pin.js sustabdo dar „capture“ fazėje dokumente, todėl lapą uždarome anksčiau – lange.
    window.addEventListener('click', function (event) {
        // event.detail – tikras bakstelėjimas ar pelė, ne klaviatūra.
        if (event.detail && Date.now() - movedAt < quietMs && chrome.contains(event.target)) {
            event.preventDefault();
            event.stopPropagation();

            return;
        }

        var link = event.target.closest ? event.target.closest('a[data-needs-pin]') : null;

        if (link && sheet.contains(link)) {
            dismiss();
        }
    }, true);

    // Paprasta nuoroda („Web size“ arba originalas kompiuteryje): atsisiuntimas prasidėjo, lapo nebereikia.
    sheet.addEventListener('click', function (event) {
        if (!event.defaultPrevented && event.target.closest('a')) {
            dismiss();
        }
    });

    // photo.js: sistemos meniu atidarytas arba originalas atiduotas įprastu atsisiuntimu.
    sheet.addEventListener('ftdsk:handed-over', close);

    if (desktop.addEventListener) {
        desktop.addEventListener('change', function () {
            if (desktop.matches) {
                close();
            }
        });
    }
})();
