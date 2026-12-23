/*
 * ftdsk: „Išsaugoti nuotrauką“ vienos nuotraukos puslapyje (B-02, PR 4; D-033, D-077, Q-017).
 *
 * Be šio failo nuoroda veikia pati: serveris patikrina prieigą ir nukreipia į pasirašytą saugyklos nuorodą,
 * naršyklė atsisiunčia originalą su jo vardu. Čia tik telefone ar planšetėje, kai naršyklė moka perduoti failus
 * sistemos meniu „Pasidalinti“ (iPhone: „Išsaugoti vaizdą“ įrašo į „Nuotraukas“), failas parsiunčiamas iš
 * saugyklos ir perduodamas meniu. Kompiuteryje lieka paprastas atsisiuntimas. Kas nors nepavyko – irgi.
 * Baitai niekada neina per programą (4 invariantas).
 *
 * Tekstai ateina iš serverio (lang/lt/ftdsk.php).
 */
(function () {
    'use strict';

    var link = document.getElementById('photo-save');
    var configElement = document.getElementById('photo-config');

    if (!link || !configElement || !window.fetch || !window.File || !window.matchMedia
        || !navigator.share || !navigator.canShare) {
        return;
    }

    // Kompiuteris su pele „Pasidalinti“ meniu irgi turi, bet ten žmogus laukia failo atsisiuntimų aplanke.
    if (!window.matchMedia('(pointer: coarse)').matches) {
        return;
    }

    var config = JSON.parse(configElement.textContent);
    // Keičiamas tik pavadinimas: mažoji eilutė po juo (dydis ir svoris) lieka.
    var title = link.querySelector('.viewer__name') || link;
    var label = title.textContent;
    // „idle“ – laukiama paspaudimo; „fetching“ – failas siunčiamas („Ruošiama…“); „opening“ – meniu atsidaro.
    var phase = 'idle';
    // Kiekvienas paspaudimas gauna numerį: pavėlavę senų paspaudimų atsakymai ir laikmačiai nieko nebekeičia.
    var turn = 0;
    // Parsiųstas failas, kuris laukia kito paspaudimo (žr. offer).
    var ready = null;
    // Kada pradėtas dabartinis siuntimas ir kaip jį nutraukti (AbortController yra ne visur).
    var fetchStartedAt = 0;
    var aborter = null;

    // „Paruošta“ lape rodoma kitaip (ftdsk.css).
    function caption(text) {
        title.textContent = text;
        link.classList.toggle('is-ready', text === config.ready);
    }

    // Atsisiuntimų lapas (download-sheet.js) nebereikalingas: meniu atidarytas arba toliau viską daro kitas langas.
    function handedOver() {
        link.dispatchEvent(new window.CustomEvent('ftdsk:handed-over', { bubbles: true }));
    }

    function plainDownload() {
        ready = null;
        phase = 'idle';
        caption(label);
        window.location.assign(link.href);
        handedOver();
    }

    // Siuntimas nutraukiamas, pavėlavęs atsakymas nieko nebekeičia, parsiųstas failas pamirštamas.
    function reset() {
        turn += 1;

        if (aborter) {
            aborter.abort();
        }

        aborter = ready = null;
        phase = 'idle';
        caption(label);
    }

    // Svečias atsisakė ar pasirinko kitą atsisiuntimą: nutraukiamas tik ruošimas, jau paruoštas failas lieka.
    function stop() {
        if (phase === 'fetching') {
            reset();
        }
    }

    function succeeded(response) {
        if (!response.ok) {
            throw new Error('HTTP ' + response.status);
        }

        return response;
    }

    // Serverio atsisakymas: kodas (docs/favorites.md) sako, ko dar paklausti svečio.
    function refused(response) {
        return response.json().catch(function () { return null; }).then(function (data) {
            throw Object.assign(new Error('HTTP ' + response.status), { code: data && data.error, text: data && data.message });
        });
    }

    // Serveris išduoda naują 15 min. nuorodą, paskui failas parsiunčiamas tiesiai iš saugyklos (jai reikia CORS GET).
    function load(signal) {
        return fetch(link.href, { headers: { Accept: 'application/json' }, signal: signal })
            .then(function (response) { return response.status === 403 ? refused(response) : succeeded(response).json(); })
            .then(function (issued) {
                return fetch(issued.url, { credentials: 'omit', signal: signal })
                    .then(succeeded)
                    .then(function (fileResponse) { return fileResponse.blob(); })
                    .then(function (blob) {
                        return new File([blob], issued.name, { type: issued.type });
                    });
            });
    }

    function cancelled(reason) {
        return Object.assign(new Error(reason), { cancelled: true });
    }

    function fetchFile(retried, owner) {
        return load(aborter ? aborter.signal : undefined).catch(function (error) {
            if (error.code === 'download_pin_required' && window.ftdskPin && turn === owner) {
                // Fotografas pakeitė PIN, kol puslapis buvo atidarytas: toliau viską daro langas (pin.js).
                handedOver();
                window.ftdskPin.open(link);

                throw cancelled('PIN required');
            }

            if (error.code === 'download_email_required' && !retried && window.ftdskFavorites && typeof window.ftdskFavorites.askEmail === 'function') {
                return window.ftdskFavorites.askEmail(error.text || null).then(function (saved) {
                    if (!saved || turn !== owner) {
                        throw cancelled('Email cancelled');
                    }

                    return fetchFile(true, owner);
                });
            }

            throw error;
        });
    }

    // Sistemos meniu atidaromas tik netrukus po paspaudimo. Tą patį NotAllowedError naršyklė meta ir tada, kai failo
    // tipo nepriima (Chrome Android – HEIC), todėl „bakstelėk dar kartą“ rodomas tik tada, kai nuo paspaudimo praėjo
    // ilgiau nei config.retryAfterMs ir failas parsiųstas šiuo paspaudimu: kitas paspaudimas dalijasi be laukimo.
    // Kitaip – įprastas atsisiuntimas. Uždarius meniu failas lieka atmintyje.
    //
    // Kol meniu atsidaro, kiti paspaudimai nieko nedaro, bet ne ilgiau nei config.lockMs: Chrome Android ne visada
    // praneša, kad meniu užsidarė, ir mygtukas neturi užstrigti.
    function offer(file, owner, clickedAt, fetched) {
        function current() {
            return turn === owner;
        }

        if (!navigator.canShare({ files: [file] })) {
            plainDownload();

            return;
        }

        var waiting;

        try {
            waiting = navigator.share({ files: [file] });
        } catch (error) {
            plainDownload();

            return;
        }

        phase = 'opening';
        window.setTimeout(function () {
            if (current() && phase === 'opening') {
                phase = 'idle';
            }
        }, config.lockMs);

        // Antras paspaudimas („Paruošta“): meniu atsidaro iš karto, lapas nebereikalingas.
        if (!fetched) {
            handedOver();
        }

        waiting.then(function () {
            if (current()) {
                phase = 'idle';
                handedOver();
            }
        }, function (error) {
            if (!current()) {
                return;
            }

            var name = error && error.name;

            if (name === 'AbortError') {
                ready = file;
                phase = 'idle';
                handedOver();
            } else if (name === 'NotAllowedError' && fetched && Date.now() - clickedAt > config.retryAfterMs) {
                ready = file;
                phase = 'idle';
                caption(config.ready);
            } else {
                plainDownload();
            }
        });
    }

    function supported() {
        return navigator.canShare({ files: [new File([''], 'photo.jpg', { type: 'image/jpeg' })] });
    }

    // PIN langui (pin.js): originalas ruošiamas jame, o ne šiuo mygtuku.
    window.ftdskPhoto = { link: link, load: load, supported: supported, reset: reset, stop: stop, lockMs: config.lockMs };

    link.addEventListener('click', function (event) {
        // Jei naršyklė nuotraukų failų meniu neperduoda, paliekame įprastą nuorodą: ji pati pradeda atsisiuntimą.
        if (!supported()) {
            return;
        }

        event.preventDefault();

        // Meniu atsidaro arba tai atsitiktinis dvigubas bakstelėjimas ką tik pradėjus siųsti.
        if (phase === 'opening' || (phase === 'fetching' && Date.now() - fetchStartedAt < config.lockMs)) {
            return;
        }

        turn += 1;
        var owner = turn;
        var clickedAt = Date.now();

        if (phase === 'fetching') {
            // Antras paspaudimas, kai failas siunčiamas ilgiau (lėtas ar pakibęs ryšys): siuntimas nutraukiamas,
            // o originalas atsisiunčiamas įprastai.
            if (aborter) {
                aborter.abort();
            }

            plainDownload();

            return;
        }

        if (ready !== null) {
            var file = ready;
            ready = null;
            caption(label);
            offer(file, owner, clickedAt, false);

            return;
        }

        phase = 'fetching';
        fetchStartedAt = clickedAt;
        aborter = window.AbortController ? new window.AbortController() : null;
        caption(config.saving);
        fetchFile(false, owner).then(function (fetched) {
            if (turn === owner) {
                caption(label);
                offer(fetched, owner, clickedAt, true);
            }
        }, function (error) {
            if (turn !== owner) {
                return;
            }

            if (error && error.cancelled) {
                phase = 'idle';
                caption(label);

                return;
            }

            plainDownload();
        });
    });
})();
