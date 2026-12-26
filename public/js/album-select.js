/*
 * ftdsk: nuotraukų žymėjimas fotografo albumo ekrane ir veiksmai su pažymėtomis (kompiuteryje).
 *
 * Pažymėjimas – tie patys formos varneliai photos[]: be šio failo veikia įprasta forma su patvirtinimu.
 * Siauriau nei 1000 px juosta atsiranda režime „Žymėti“.
 * Trinama be klausimo, bet 10 sekundžių galima atkurti. Skaičius (skyrių, svečių) ir viršelį po veiksmo atsiunčia
 * serveris; skyrių antraštėse tinklelyje – kiek plytelių po jomis.
 * Į kitą skyrių – mygtuku ir langu arba pele užtempus ant skyriaus kairėje; po to ekraną nupiešia serveris.
 */
(function () {
    'use strict';

    // Platus ekranas be lietimo. Planšetėje paspaudimas tik perjungia varnelį.
    var wide = window.matchMedia('(min-width: 1000px)');
    var touch = window.matchMedia('(pointer: coarse)');

    function mouse() {
        return wide.matches && !touch.matches;
    }

    document.addEventListener('DOMContentLoaded', function () {
        var form = document.querySelector('[data-album-grid]');
        var bar = document.querySelector('[data-album-selection]');
        if (!form || !bar) return;

        var corner = Number(form.dataset.corner); // kampas, kuris prideda ir nuima (config/ftdsk.php)
        var mode = document.querySelector('[data-album-mode]');
        var anchor = null;
        var busy = false;
        var selecting = false; // telefono režimas „Žymėti“
        var reordered = 0; // kiek kartų perkelta: po to „Atkurti“ vietas nupiešia serveris

        document.documentElement.setAttribute('data-album-select', '');

        function boxes() {
            return Array.prototype.slice.call(form.querySelectorAll('input[name="photos[]"]'));
        }

        function chosen() {
            return boxes().filter(function (box) { return box.checked; });
        }

        function show() {
            var count = chosen().length;
            var cover = bar.querySelector('[data-album-cover-set]');
            // Pele juosta atsiranda pažymėjus, telefone – režime „Žymėti“, ir ten negalimi veiksmai lieka blankūs.
            bar.hidden = mouse() ? count === 0 : !selecting;
            bar.querySelector('[data-album-count]').textContent = bar.dataset.count.replace(':count', count);
            cover.hidden = mouse() && count !== 1;
            bar.querySelectorAll('button').forEach(function (button) {
                var needs = !button.hasAttribute('data-album-clear');
                button.disabled = busy || (needs && (count === 0 || (button === cover && count !== 1)));
            });
            if (mode) mode.disabled = busy;
            // Kol serveris keičia sąrašą, peržiūra neatidaroma (album-viewer.js).
            form.toggleAttribute('data-busy', busy);
        }

        function only(box) {
            boxes().forEach(function (other) { other.checked = other === box; });
        }

        function range(box) {
            var all = boxes();
            var from = all.indexOf(anchor);
            var to = all.indexOf(box);
            if (from < 0) from = to;
            all.forEach(function (other, i) { other.checked = i >= Math.min(from, to) && i <= Math.max(from, to); });
        }

        form.addEventListener('click', function (event) {
            var tile = event.target.closest('.album__tile');
            if (!tile || !mouse()) return;
            // Antras dvigubo paspaudimo paspaudimas žymėjimo nebekeičia – jį atidaro peržiūra (album-viewer.js).
            if (event.detail > 1 && !event.shiftKey && !event.metaKey && !event.ctrlKey && event.target.type !== 'checkbox') return event.preventDefault();

            var box = tile.querySelector('input');
            var frame = tile.querySelector('.album__frame').getBoundingClientRect();
            // Paspaudus patį varnelį naršyklė jį jau perjungė.
            var native = event.target === box;
            var cornered = event.clientX - frame.left < corner && event.clientY - frame.top < corner;
            if (!native) event.preventDefault();

            if (event.shiftKey) {
                range(box);
            } else {
                if (!native) {
                    if (cornered || event.metaKey || event.ctrlKey) {
                        box.checked = !box.checked;
                    } else {
                        var alone = box.checked && chosen().length === 1;
                        only(box);
                        if (alone) box.checked = false;
                    }
                }
                anchor = box;
            }

            box.focus({ preventScroll: true });
            show();
        });

        form.addEventListener('change', show);

        function turn(on) {
            selecting = on;
            document.documentElement.toggleAttribute('data-album-selecting', on);
            show();
        }

        // „Žymėti“ ir „Baigti“: baigus pažymėjimas nuimamas.
        function select(on) {
            if (!on) boxes().forEach(function (other) { other.checked = false; });
            turn(on);
        }
        var picking = form.querySelector('[data-album-mark]');
        picking.addEventListener('click', function () {
            select(true);
            bar.querySelector('[data-album-clear]').focus({ preventScroll: true });
        });
        function adapt() {
            document.documentElement.toggleAttribute('data-album-mouse', mouse());
            // Tempiama plytelė, o ne paveikslėlis: dar neatsiųsto paveikslėlio naršyklė nepaima.
            form.querySelectorAll('.album__tile').forEach(function (tile) {
                tile.draggable = mouse();
                tile.querySelector('.grid__image').draggable = false;
            });
            // Pažymėjimas lieka: siaurame ekrane jis matomas režime „Žymėti“, plačiame – be režimo.
            turn(!wide.matches && (selecting || chosen().length > 0));
        }
        [wide, touch].forEach(function (query) {
            if (query.addEventListener) query.addEventListener('change', adapt);
        });
        adapt();

        // Aukštyn ir žemyn – artimiausias pagal vietą ekrane, o ne pagal eilės numerį.
        function neighbour(box, key) {
            var all = boxes();
            var at = all.indexOf(box);
            if (key === 'ArrowLeft') return all[at - 1];
            if (key === 'ArrowRight') return all[at + 1];

            var centre = function (other) {
                var r = other.closest('.album__frame').getBoundingClientRect();

                return { x: r.left + r.width / 2, y: r.top };
            };
            var here = centre(box);
            var sign = key === 'ArrowDown' ? 1 : -1;
            var best = null;
            var distance = null;

            for (var i = at + sign; all[i]; i += sign) {
                var there = centre(all[i]);
                if ((there.y - here.y) * sign <= 1) continue; // ta pati eilė
                if (best !== null && Math.abs(there.y - distance.y) > 1) break; // jau dar tolesnė eilė
                if (distance === null || Math.abs(there.x - here.x) < Math.abs(distance.x - here.x)) {
                    best = all[i];
                    distance = there;
                }
            }

            return best;
        }

        // Ne lotyniškoje klaviatūroje key yra kita raidė – tada žiūrima, kuris klavišas paspaustas.
        function letter(event) {
            return /^[a-z]$/i.test(event.key) ? event.key.toLowerCase() : event.code.replace('Key', '').toLowerCase();
        }

        // Cmd/Ctrl+Z – tas pats „Atkurti“: iki mygtuko klaviatūra praktiškai nenueitų.
        document.addEventListener('keydown', function (event) {
            if (!mouse() || !(event.metaKey || event.ctrlKey) || event.shiftKey || event.altKey || letter(event) !== 'z') return;
            // Teksto laukuose Cmd/Ctrl+Z – jų pačių; fokusas po veiksmo gali būti juostoje, pranešime ar niekur.
            if (event.target.matches('textarea, select, input:not([type="checkbox"]):not([type="range"])') || document.querySelector('dialog[open]')) return;
            if (window.ftdskAlbumUndo()) event.preventDefault();
        });

        form.addEventListener('keydown', function (event) {
            var box = event.target;
            if (!mouse() || box.name !== 'photos[]' || document.querySelector('dialog[open]')) return;

            var command = event.metaKey || event.ctrlKey;
            if (command && letter(event) === 'a') {
                boxes().forEach(function (other) { other.checked = true; });
            } else if (event.key === 'Enter') {
                box.checked = !box.checked;
                anchor = box;
            } else if (event.key === 'Escape') {
                boxes().forEach(function (other) { other.checked = false; });
            } else if (event.key === 'Delete' || event.key === 'Backspace') {
                remove();
            } else if (/^Arrow/.test(event.key) && !command && !event.altKey && !event.shiftKey) {
                // Su klavišais-modifikatoriais rodyklės lieka naršyklei (atgal, slinkimas).
                var next = neighbour(box, event.key);
                if (next) {
                    only(next);
                    anchor = next;
                    next.focus();
                    next.closest('.grid__item').scrollIntoView({ block: 'nearest' });
                }
            } else {
                return;
            }

            event.preventDefault();
            show();
        });

        bar.querySelector('[data-album-clear]').addEventListener('click', function () {
            if (selecting) {
                select(false);

                return picking.focus({ preventScroll: true });
            }
            var first = chosen()[0];
            boxes().forEach(function (other) { other.checked = false; });
            show();
            // Mygtukas dingo kartu su juosta: klaviatūra tęsia tinklelyje.
            if (first) first.focus({ preventScroll: true });
        });
        bar.querySelector('[data-album-delete]').addEventListener('click', remove);

        // Užklausa JSON kūnu: forma su tūkstančiais laukų atsiremtų į PHP max_input_vars.
        function send(url, data) {
            return window.fetch(url, {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    Accept: 'application/json',
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': form.querySelector('input[name="_token"]').value,
                },
                body: JSON.stringify(data),
            }).then(function (response) {
                if (response.status === 401 || response.status === 419) {
                    window.location.reload(); // įrenginys atšauktas ar sesija pasibaigė

                    return new Promise(function () {});
                }

                return response.json().catch(function () { return {}; }).then(function (body) {
                    if (!response.ok) {
                        if (response.status === 422 && body.errors && body.errors.section) throw new Error(body.errors.section[0]);
                        // Kurios nors nuotraukos albume nebėra (ištrinta kitame lange): ekranas pasenęs.
                        if (response.status === 422 && body.errors && body.errors.photos) {
                            redraw();

                            return new Promise(function () {});
                        }
                        // Be netinkamo skyriaus vardo, tik 409 atsakymo tekstą verta parodyti (nėra vietos).
                        throw new Error(response.status === 409 && body.message ? body.message : form.dataset.failed);
                    }

                    return body;
                });
            });
        }

        function reason(error) {
            return error instanceof TypeError ? form.dataset.failed : error.message;
        }

        // Mygtukai vykdymo metu išjungti ir netenka fokuso: po atsakymo jis grąžinamas.
        function refocus(from) {
            if (from) from.focus({ preventScroll: true });
        }

        function failed(from) {
            return function (error) {
                busy = false;
                show();
                refocus(from);
                window.ftdskAlbumNotice(reason(error));
            };
        }

        // Serveris pakeitė ne tiek, kiek prašyta: ekraną nupiešia jis. Be filtro – tuščio skyriaus puslapio nėra.
        function redraw() {
            window.location.assign(window.location.pathname);
        }

        // Perkeltos lieka savo skyriuje ir tarpusavio tvarka – kaip serveryje (AlbumOrderController::photos).
        function move(to) {
            var picked = chosen();
            if (busy || picked.length === 0) return;

            var ids = picked.map(function (box) { return box.value; });
            var from = document.activeElement;
            busy = true;
            show();

            send(form.dataset.moveUrl, { photos: ids, to: to }).then(function (body) {
                var items = picked.map(function (box) { return box.closest('.grid__item'); });
                if (to === 'start') items.slice().reverse().forEach(function (item) { item.parentNode.prepend(item); });
                else items.forEach(function (item) { item.parentNode.append(item); });
                reordered += 1;
                if (mode) mode.value = body.mode;
                busy = false;
                show();
                refocus(from);
            }, failed(from));
        }

        function sort() {
            var before = mode.dataset.saved;
            busy = true;
            show();

            send(form.dataset.orderUrl, { mode: mode.value }).then(function () { window.location.reload(); }, function (error) {
                mode.value = before;
                failed(mode)(error);
            });
        }

        function mark(cover) {
            form.querySelectorAll('.album__tile').forEach(function (tile) {
                tile.querySelector('.album__cover-mark').hidden = !cover || tile.querySelector('input').value !== cover.id;
            });

            var image = document.querySelector('[data-album-cover] img');
            if (!image) return;

            var name = image.nextElementSibling;
            image.hidden = name.hidden = !cover;
            if (cover) {
                image.src = cover.thumb;
                name.textContent = cover.name;
            }
        }

        function setCover() {
            var picked = chosen();
            if (busy || picked.length !== 1) return;

            var from = document.activeElement;
            busy = true;
            show();

            send(form.dataset.coverUrl, { photo: picked[0].value }).then(function (body) {
                busy = false;
                mark(body.cover);
                show();
                refocus(from);
                window.ftdskAlbumNotice(form.dataset.coverChanged);
            }, failed(from));
        }

        // Perkėlus į skyrių puslapis perkraunamas, o „Atkurti“ pasiūlymas jo laukia skirtuko atmintyje.
        var MOVED = 'ftdsk-album-moved';

        function place(name) {
            var picked = chosen();
            if (busy || picked.length === 0) return;

            var from = document.activeElement;
            busy = true;
            show();

            send(form.dataset.sectionUrl, { photos: picked.map(function (box) { return box.value; }), section: name }).then(function (body) {
                if (body.moved === 0) {
                    busy = false;
                    show();
                    refocus(from);

                    return window.ftdskAlbumNotice(form.dataset.already);
                }
                try {
                    window.sessionStorage.setItem(MOVED, JSON.stringify({
                        path: window.location.pathname,
                        text: form.dataset.moved.replace(':count', body.moved),
                        undo: body.undo,
                        until: Date.now() + Number(form.dataset.undo) * 1000,
                    }));
                } catch (error) {
                    // Saugykla neprieinama: perkelta, tik be „Atkurti“.
                }
                var emptied = !form.dataset.guest && picked.length === boxes().length;
                picked.forEach(function (box) { box.checked = false; });
                if (emptied) redraw();
                else window.location.reload();
            }, failed(from));
        }

        function offerBack(text, undo, seconds) {
            window.ftdskAlbumNotice(text, {
                seconds: seconds,
                action: form.dataset.restore,
                run: function () {
                    if (busy) return false;
                    busy = true;
                    show();
                    send(form.dataset.sectionUndoUrl, { undo: undo }).then(function () { window.location.reload(); }, function (error) {
                        busy = false;
                        show();
                        offerBack(reason(error), undo, Number(form.dataset.undo));
                    });
                },
            });
        }

        (function () {
            var moved = null;
            try {
                moved = JSON.parse(window.sessionStorage.getItem(MOVED));
                window.sessionStorage.removeItem(MOVED);
            } catch (error) {
                return;
            }
            var left = moved ? (moved.until - Date.now()) / 1000 : 0;
            if (left > 0 && moved.path === window.location.pathname) offerBack(moved.text, moved.undo, left);
        })();

        // Langas su skyriais ir naujo skyriaus lauku.
        var sections = document.querySelector('[data-album-section-dialog]');
        if (sections) {
            bar.querySelector('[data-album-section-open]').addEventListener('click', function () { sections.showModal(); });
            sections.addEventListener('click', function (event) {
                var to = event.target.closest('[data-album-section-to]');
                // Paspaudus šalia lango taikinys – pats <dialog>.
                if (to || event.target === sections || event.target.closest('[data-album-section-close]')) sections.close();
                if (to) place(to.dataset.albumSectionTo);
            });
            sections.querySelector('form').addEventListener('submit', function (event) {
                event.preventDefault();
                var name = event.target.querySelector('input').value.trim();
                if (name === '') return;
                sections.close();
                place(name);
            });
        }

        // Pele: tempiama pažymėtų grupė arba viena nepažymėta.
        var dragging = false;
        function over(link) {
            document.querySelectorAll('[data-album-drop]').forEach(function (other) { other.toggleAttribute('data-over', other === link); });
        }
        form.addEventListener('dragstart', function (event) {
            var tile = event.target.closest && event.target.closest('.album__tile');
            if (!tile || !mouse() || busy) return;
            var box = tile.querySelector('input');
            dragging = true;
            event.dataTransfer.effectAllowed = 'move';
            event.dataTransfer.setData('text/plain', tile.querySelector('.album__file').textContent);
            // Pakeitus puslapį pačiame „dragstart“, Chrome tempimą nutraukia.
            window.setTimeout(function () {
                if (!box.checked) only(box);
                anchor = box;
                show();
            });
        });
        document.addEventListener('dragend', function () {
            dragging = false;
            over(null);
        });
        document.querySelectorAll('[data-album-drop]').forEach(function (link) {
            link.addEventListener('dragover', function (event) {
                if (!dragging) return;
                event.preventDefault();
                event.dataTransfer.dropEffect = 'move';
                over(link);
            });
            link.addEventListener('dragleave', function () { over(null); });
            link.addEventListener('drop', function (event) {
                if (!dragging) return;
                event.preventDefault();
                over(null);
                place(link.dataset.albumDrop);
            });
        });

        bar.querySelectorAll('[data-album-move]').forEach(function (button) {
            button.addEventListener('click', function () { move(button.dataset.albumMove); });
        });
        bar.querySelector('[data-album-cover-set]').addEventListener('click', setCover);
        if (mode) {
            mode.dataset.saved = mode.value;
            mode.addEventListener('change', sort);
        }

        function remove() {
            var picked = chosen();
            if (busy || picked.length === 0) return;

            var ids = picked.map(function (box) { return box.value; });
            var from = document.activeElement;
            var since = reordered;
            busy = true;
            show();

            send(form.action, { photos: ids, confirm: 1 }).then(function (body) {
                if (body.deleted !== ids.length) return redraw();

                var at = boxes().indexOf(picked[0]);
                var removed = picked.map(function (box) {
                    var item = box.closest('.grid__item');
                    var place = { item: item, list: item.parentNode, next: item.nextSibling };
                    box.checked = false;
                    item.remove();

                    return place;
                });
                busy = false;
                numbers(body);
                show();
                // Klaviatūra tęsia nuo tos pačios vietos.
                var left = boxes();
                if (left.length) left[Math.min(at, left.length - 1)].focus();

                undo(form.dataset.deleted.replace(':count', ids.length), ids, removed, since);
            }, failed(from));
        }

        function undo(text, ids, removed, since) {
            window.ftdskAlbumNotice(text, {
                seconds: Number(form.dataset.undo),
                action: form.dataset.restore,
                run: function () {
                    if (busy) return false; // dar trinama: pasiūlymas lieka
                    restore(ids, removed, since);
                },
                // Nebėra ką rodyti: tuščio albumo ar skyriaus ekraną nupiešia serveris.
                gone: function () { if (boxes().length === 0) redraw(); },
            });
        }

        function restore(ids, removed, since) {
            busy = true;
            show();

            send(form.dataset.restoreUrl, { photos: ids }).then(function (body) {
                // Po perkėlimo ar kitos tvarkos senos vietos nebegalioja.
                if (body.restored !== ids.length) return redraw();
                if (since !== reordered) return window.location.reload();

                // Atvirkščia tvarka: kiekvieno kaimynas „po manęs“ jau grįžęs į vietą.
                removed.slice().reverse().forEach(function (place) {
                    // Kaimyną galėjo jau išimti kitas trynimas.
                    place.list.insertBefore(place.item, place.next && place.next.parentNode === place.list ? place.next : null);
                });
                busy = false;
                numbers(body);
                show();
                removed[0].item.querySelector('input').focus();
            }, function (error) {
                busy = false;
                show();
                // Nepavyko: klaidos tekstas ir tas pats „Atkurti“ dar kartą.
                undo(reason(error), ids, removed, since);
            });
        }

        // Skaičius duoda serveris; skyriaus antraštėje – kiek plytelių po ja (svečio atrankoje tai tik jo dalis).
        function numbers(body) {
            document.querySelectorAll('[data-album-number]').forEach(function (element) {
                var key = element.dataset.albumNumber;
                var guest = key.indexOf('guest:') === 0 && body.guests[key.slice(6)];

                if (key === 'total') element.textContent = body.total;
                else if (key.indexOf('section:') === 0) element.textContent = body.sections[key.slice(8)] || 0;
                else element.textContent = guest ? guest.count : 0;
            });

            var names = document.getElementById('album-file-names');
            if (names) names.textContent = (body.guests[form.dataset.guest] || { names: '' }).names;

            form.querySelectorAll('ul.grid').forEach(function (list) {
                var heading = list.previousElementSibling;
                var empty = list.children.length === 0;
                list.hidden = empty;

                if (heading && heading.matches('.album__group')) {
                    heading.hidden = empty;
                    heading.querySelector('span').textContent = list.children.length;
                }
            });

            mark(body.cover);
        }
    });
})();
