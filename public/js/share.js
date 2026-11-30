/*
 * ftdsk: įkėlimo ekrano dalis „perduoti klientui“ (D-074, D-122).
 *
 * Adresas rodomas nuo albumo sukūrimo, tekstas klientui – įkėlimui pasibaigus. Visus tekstus ir būseną duoda
 * serveris (App\Services\GalleryShare). Jo klausiama iš naujo, kai įkėlimas sustoja, kai fotografas grįžta
 * į skirtuką ir – tik matomame skirtuke – kol būsena turi pasikeisti savaime.
 */
window.ftdskShare = (function () {
    'use strict';

    var config = JSON.parse(document.getElementById('upload-config').textContent);

    var el = {
        root: document.getElementById('share'),
        link: document.getElementById('share-link'),
        url: document.getElementById('share-url'),
        state: document.getElementById('share-state'),
        email: document.getElementById('share-email'),
        client: document.getElementById('share-client'),
        message: document.getElementById('share-message'),
    };

    var share = config.share;
    var working = false;
    var finished = false;
    var timer = null;
    // Paskutinės užklausos numeris: pavėlavęs senesnis atsakymas naujesnio neperrašo.
    var asked = 0;

    function render() {
        el.root.hidden = !share;

        if (!share) {
            return;
        }

        el.link.hidden = !share.url;
        fill(el.url, share.url || '');
        el.state.textContent = share.state;
        el.email.hidden = !share.needs_email;
        el.client.hidden = !finished || !share.message;
        fill(el.message, share.message || '');
    }

    // Pasikeitus tekstui „Nukopijuota“ nebegalioja: iškarpinėje – senasis.
    function fill(field, value) {
        if (field.value !== value) {
            field.value = value;
            copied(field.id, '');
        }
    }

    // retry – ankstesnė užklausa nepavyko: bandoma vėl, net jei sena būsena nesitikėjo keistis.
    function schedule(retry) {
        clearTimeout(timer);

        if (!working && !document.hidden && share && (retry || share.waiting)) {
            timer = setTimeout(refresh, config.shareCheckSeconds * 1000);
        }
    }

    function refresh() {
        var number = ++asked;

        clearTimeout(timer);

        fetch(share.status_url, { credentials: 'same-origin', headers: { Accept: 'application/json' } })
            .then(function (response) {
                // 4xx: įrenginys atšauktas ar albumo nebėra – sena būsena nebegalioja, klausti toliau nėra prasmės.
                if (response.status >= 400 && response.status < 500 && response.status !== 429) {
                    if (number === asked) {
                        share = null;
                        render();
                    }

                    return null;
                }

                if (!response.ok) {
                    throw new Error('Share status: ' + response.status);
                }

                return response.json().then(function (data) {
                    if (number === asked) {
                        share = data;
                        render();
                        schedule();
                    }
                });
            })
            .catch(function (error) {
                window.console.warn(error);

                // Nėra ryšio arba serveris laikinai neatsako: bandoma vėliau.
                if (number === asked) {
                    schedule(true);
                }
            });
    }

    function copied(id, text) {
        document.querySelector('[data-copied="' + id + '"]').textContent = text;
    }

    function copy(id) {
        var field = document.getElementById(id);
        // Be https (arba naršyklei atsisakius) tekstas pažymimas, kad fotografas nukopijuotų pats.
        var manual = function () {
            field.focus();
            field.select();
            copied(id, config.shareTexts.copy_manually);
        };

        if (!navigator.clipboard) {
            manual();

            return;
        }

        navigator.clipboard.writeText(field.value).then(function () {
            copied(id, config.shareTexts.copied);
        }, manual);
    }

    Array.prototype.forEach.call(el.root.querySelectorAll('[data-copy]'), function (button) {
        button.addEventListener('click', function () {
            copy(button.dataset.copy);
        });
    });

    // Grįžus į skirtuką (pvz., nurodžius el. paštą ar pakeitus prieigą kitame) būsena paklausiama iš naujo.
    function comeBack() {
        if (document.hidden) {
            clearTimeout(timer);
        } else if (share) {
            refresh();
        }
    }

    document.addEventListener('visibilitychange', comeBack);
    window.addEventListener('focus', comeBack);

    render();
    schedule();

    return {
        // Albumas ką tik sukurtas nutempus aplanką: adresas žinomas iš karto.
        album: function (data) {
            share = data;
            render();
        },
        // Kviečiama dažnai; veikia tik pasikeitus. Įkėlimui sustojus (ir nesėkmingai) būsena paklausiama iš naujo.
        update: function (busy, done) {
            if (busy === working && done === finished) {
                return;
            }

            var stopped = working && !busy;

            working = busy;
            finished = done;
            render();

            if (busy) {
                clearTimeout(timer);
            } else if (stopped && share) {
                refresh();
            }
        },
    };
})();
