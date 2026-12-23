/*
 * ftdsk: listant vienos nuotraukos peržiūrą (klavišais, nuorodomis ar pirštu) puslapis neperkraunamas: parsiunčiamas
 * kaimyno puslapis ir iš jo perrašomi šio puslapio atributai bei tekstai – elementai lieka tie patys, todėl kitų
 * scenarijų klausytojai galioja. Kas nors ne taip – atsidaro įprasta nuoroda.
 */
(function () {
    'use strict';

    var chrome = document.querySelector('.viewer__chrome');
    var frame = document.querySelector('.viewer__frame');

    if (!chrome || !frame || !window.fetch || !window.DOMParser || !window.history.replaceState) {
        return;
    }

    var sheet = document.getElementById('viewer-downloads');

    var image = frame.querySelector('.viewer__image');
    // Ekrano skaitytuvas perskaito naują numerį.
    document.querySelector('.viewer__position').setAttribute('aria-live', 'polite');
    var pages = {};
    // Kiekvienas perėjimas gauna numerį: pavėlavę atsakymai nebekeičia kadro.
    var seq = 0;

    function path(url) {
        return new URL(url, window.location.href).pathname;
    }

    // Ar tame puslapyje tie patys valdikliai (širdelės, atsisiuntimai): jei ne, jį reikia atidaryti iš naujo.
    function shape(doc) {
        var other = doc.querySelector('.viewer__chrome');

        return !!other && ['viewer__chrome--no-marks', 'viewer__chrome--no-download'].every(function (name) {
            return other.classList.contains(name) === chrome.classList.contains(name);
        });
    }

    function page(url) {
        if (!pages[url]) {
            pages[url] = window.fetch(url, { credentials: 'same-origin', headers: { Accept: 'text/html' } })
                .then(function (response) {
                    if (response.status !== 200 || path(response.url) !== path(url)) {
                        throw new Error('HTTP ' + response.status);
                    }

                    return response.text();
                })
                .then(function (html) {
                    var doc = new window.DOMParser().parseFromString(html, 'text/html');
                    var next = doc.querySelector('img.viewer__image');

                    if (!next || !shape(doc)) {
                        throw new Error('other page');
                    }

                    [next, doc.querySelector('.viewer__thumb')].forEach(function (img) {
                        if (img) {
                            new window.Image().src = img.getAttribute('src');
                        }
                    });

                    return doc;
                });
            pages[url].catch(function () { delete pages[url]; });
        }

        return pages[url];
    }

    function link(name) {
        return chrome.querySelector('a.viewer__' + name);
    }

    function preload() {
        var near = {};
        var here = window.location.href;

        // Ką tik parsiųstas dabartinis puslapis bus kaimynas po kito žingsnio.
        if (pages[here]) {
            near[here] = pages[here];
        }

        [link('prev'), link('next')].forEach(function (a) {
            if (a) {
                near[a.href] = page(a.href);
            }
        });
        pages = near;
    }

    function copy(doc, selector, names) {
        var mine = document.querySelector(selector);
        var theirs = doc.querySelector(selector);

        if (mine && theirs) {
            names.forEach(function (name) {
                if (theirs.hasAttribute(name)) {
                    mine.setAttribute(name, theirs.getAttribute(name));
                } else {
                    mine.removeAttribute(name);
                }
            });
        }
    }

    // Dydis ir svoris po atsisiuntimo pavadinimu. Paties pavadinimo neliečiame: jį keičia photo.js („Ruošiama…“).
    function note(doc, selector) {
        var mine = document.querySelector(selector + ' .viewer__note');
        var theirs = doc.querySelector(selector + ' .viewer__note');

        if (mine && theirs) {
            mine.textContent = theirs.textContent;
        }
    }

    // Nuoroda, kurios vienoje nuotraukoje yra, o kitoje ne (kraštai, 2048 px).
    function toggle(doc, selector, parent, before) {
        var mine = parent && parent.querySelector(selector);
        var theirs = doc.querySelector(selector);

        if (mine && !theirs) {
            mine.parentNode.removeChild(mine);
        } else if (!mine && theirs && parent) {
            parent.insertBefore(document.importNode(theirs, true), before);
        }
    }

    // Kol naujas kadras kraunasi, matyti jo miniatiūra; paskui jis išryškėja (ftdsk.css).
    function reveal() {
        image.classList.toggle('is-loading', !image.complete);
    }

    function apply(doc, url) {
        var nav = chrome.querySelector('.viewer__nav');
        var focused = document.activeElement;

        // Pirmiausia: Safari per dažną replaceState meta klaidą, ir tada dar niekas nepakeista (žr. go).
        window.history.replaceState(window.history.state, '', url);
        image.classList.add('is-loading');
        copy(doc, '.viewer__thumb', ['src', 'style']);
        copy(doc, '.viewer__image', ['src', 'style', 'width', 'height', 'alt']);
        reveal();
        toggle(doc, 'a.viewer__prev', nav, nav.firstChild);
        toggle(doc, 'a.viewer__next', nav, null);
        toggle(doc, 'a.viewer__web', sheet, document.getElementById('viewer-cancel'));
        copy(doc, 'a.viewer__prev', ['href']);
        copy(doc, 'a.viewer__next', ['href']);
        copy(doc, 'a.viewer__web', ['href', 'data-needs-pin']);
        copy(doc, '#photo-save', ['href', 'data-needs-pin']);
        note(doc, 'a.viewer__web');
        note(doc, '#photo-save');
        copy(doc, '.viewer__back', ['href']);
        copy(doc, '.viewer__report a', ['href']);
        copy(doc, '[data-heart]', ['data-heart', 'aria-label']);
        document.querySelector('.viewer__position').textContent = doc.querySelector('.viewer__position').textContent;
        // Kraštinėje nuotraukoje nuoroda, ant kurios buvo fokusas, dingsta.
        if (focused && focused !== document.body && !focused.isConnected && (link('next') || link('prev'))) {
            (link('next') || link('prev')).focus();
        }

        // gestures.js: nebaigtas judesys liko senam kadrui.
        document.dispatchEvent(new window.CustomEvent('ftdsk:photo-changed'));

        if (window.ftdskFavorites) {
            window.ftdskFavorites.photoChanged();
        }

        if (window.ftdskPhoto) {
            window.ftdskPhoto.reset();
        }

        var pin = doc.getElementById('pin-config');

        if (pin && window.ftdskPin) {
            window.ftdskPin.photo(JSON.parse(pin.textContent).texts.photo);
        }
    }

    // Kadras atsiranda $from px nuo savo vietos ir grįžta į ją.
    function slide(from) {
        frame.classList.add('is-dragging');
        frame.style.transform = from ? 'translateX(' + from + 'px)' : '';
        frame.getBoundingClientRect();
        frame.classList.remove('is-dragging');
        frame.style.transform = '';
    }

    function go(url, from) {
        var turn = ++seq;

        page(url).then(function (doc) {
            if (turn === seq) {
                try {
                    apply(doc, url);
                } catch (error) {
                    window.location.assign(url);

                    return;
                }

                slide(from);
                preload();
            }
        }, function () {
            if (turn === seq) {
                window.location.assign(url);
            }
        });
    }

    // Atidarytas lapas ar langas klavišus ir pirštus pasilieka sau.
    function busy() {
        return chrome.classList.contains('viewer__chrome--open') || !!document.querySelector('dialog[open]');
    }

    chrome.addEventListener('click', function (event) {
        var a = event.target.closest('a.viewer__prev, a.viewer__next');

        if (a && !event.defaultPrevented && event.button === 0
            && !event.metaKey && !event.ctrlKey && !event.shiftKey && !event.altKey) {
            event.preventDefault();
            go(a.href, 0);
        }
    });

    document.addEventListener('keydown', function (event) {
        if (event.defaultPrevented || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey || busy()) {
            return;
        }

        var a = { ArrowLeft: link('prev'), ArrowRight: link('next') }[event.key];

        if (a) {
            event.preventDefault();
            go(a.href, 0);
        } else if (event.key === 'Escape') {
            window.location.assign(chrome.querySelector('.viewer__back').href);
        }
    });

    // gestures.js: tas pats perėjimas, kai kadrą perverčia pirštas.
    window.ftdskViewer = { go: go, link: link, busy: busy };

    // Po PIN ar grįžus į kortelę iš anksto parsiųsti puslapiai pasenę.
    function refresh() {
        pages = {};
        preload();
    }

    document.addEventListener('ftdsk:pin-accepted', refresh);
    document.addEventListener('visibilitychange', function () {
        if (!document.hidden) {
            refresh();
        }
    });

    image.addEventListener('load', reveal);
    image.addEventListener('error', function () { image.classList.remove('is-loading'); });
    reveal();

    if (document.readyState === 'complete') {
        preload();
    } else {
        window.addEventListener('load', preload);
    }
})();
