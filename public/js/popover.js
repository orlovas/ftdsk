/*
 * ftdsk: kabineto iškylantys langai ir meniu – vienintelis mechanizmas. Mygtukas ar nuoroda su data-pop-open="id"
 * atidaro <x-pop id="id">. Plačiame lange jis stovi prie savo mygtuko, siaurame – lapas iš apačios (ftdsk.css).
 * Be šio failo (ar naršyklėje be popover) nuoroda tiesiog veda į savo puslapį.
 *
 * popover="manual", o ne "auto": „auto“ nepažįsta nuorodos kaip savo mygtuko (antras paspaudimas langą uždarytų ir
 * vėl atidarytų), o iOS iki 18.3 neuždarydavo jo palietus šalia. Todėl uždarymą, Esc ir fokusą valdome čia.
 */
(function () {
    'use strict';

    if (!('popover' in HTMLElement.prototype)) return;

    var wide = window.matchMedia('(min-width: 1000px)');
    var stack = []; // atidaryti: { panel, trigger }; vidinis (submeniu) – po to, kuriame jis yra
    var pressed = false;
    var swallow = false;

    // Kiek atidarytų langų (nuo apačios) turi šį elementą savyje.
    function depth(node) {
        var found = 0;
        stack.forEach(function (entry, index) {
            if (entry.panel.contains(node)) found = index + 1;
        });

        return found;
    }

    function items(panel) {
        return Array.prototype.filter.call(panel.querySelectorAll('[role^="menuitem"]'), function (item) {
            return item.closest('[role="menu"]') === panel && item.getClientRects().length > 0;
        });
    }

    function place(entry) {
        var panel = entry.panel;
        var style = panel.style;
        var scrolled = panel.scrollTop;
        style.top = style.left = style.maxHeight = '';
        if (!wide.matches) return;

        // Atstumai – ftdsk.css kintamieji (--pop-gap, --pop-edge).
        var sizes = getComputedStyle(panel);
        var gap = parseFloat(sizes.getPropertyValue('--pop-gap')) || 0;
        var edge = parseFloat(sizes.getPropertyValue('--pop-edge')) || 0;
        var anchor = entry.trigger.getBoundingClientRect();
        var width = document.documentElement.clientWidth;
        var below = window.innerHeight - anchor.bottom - gap - edge;
        var above = anchor.top - gap - edge;
        var up = panel.offsetHeight > below && above > below;
        style.maxHeight = (up ? above : below) + 'px';
        style.top = Math.max(edge, up ? anchor.top - gap - panel.offsetHeight : anchor.bottom + gap) + 'px';

        // data-pop-end: dešinysis lango kraštas sutampa su mygtuko (dešinėje ekrano pusėje esantys mygtukai).
        var end = panel.hasAttribute('data-pop-end') || anchor.left + panel.offsetWidth > width - edge;
        var left = end ? anchor.right - panel.offsetWidth : anchor.left;
        style.left = Math.max(edge, Math.min(left, width - edge - panel.offsetWidth)) + 'px';
        panel.scrollTop = scrolled;
    }

    // Uždaro langą nr. `from` ir visus virš jo; refocus – grąžinti fokusą žemiausio uždaryto mygtukui.
    function closeFrom(from, refocus) {
        var closed = stack.splice(from);
        for (var i = closed.length - 1; i >= 0; i--) {
            closed[i].panel.hidePopover();
            closed[i].trigger.setAttribute('aria-expanded', 'false');
        }
        if (refocus && closed.length) closed[0].trigger.focus({ preventScroll: true });
    }

    function open(trigger, panel) {
        closeFrom(depth(trigger), false);
        panel.showPopover();
        stack.push({ panel: panel, trigger: trigger });
        trigger.setAttribute('aria-expanded', 'true');
        place(stack[stack.length - 1]);

        // „Uždaryti“ lapo viršuje pasiekiamas rodyklėmis, bet fokusas prasideda nuo pirmos tikros eilutės.
        var first = panel.getAttribute('role') === 'menu'
            ? items(panel).filter(function (item) { return !item.hasAttribute('data-pop-close'); })[0]
            : null;
        // data-pop-focus: laukas, į kurį rašoma iškart. Telefone ne – klaviatūra uždengtų lapą.
        var field = wide.matches ? panel.querySelector('[data-pop-focus]') : null;
        (field || first || panel).focus({ preventScroll: true });
    }

    // Lapo patamsinto fono paspausti negalima (::backdrop įvykių negauna), jie eina tiesiai į tai, kas po juo.
    // Todėl lapą uždaręs paspaudimas sulaikomas čia, dar neperėjęs į puslapį.
    window.addEventListener('click', function (event) {
        if (!swallow || event.detail === 0) return; // detail 0 – klaviatūros paspaudimas
        swallow = false;
        event.preventDefault();
        event.stopImmediatePropagation();
    }, true);

    document.addEventListener('click', function (event) {
        if (event.target.closest('[data-pop-close]')) return closeFrom(depth(event.target) - 1, true);

        var trigger = event.target.closest('[data-pop-open]');
        if (!trigger) {
            // Pasirinkus meniu eilutę meniu užsidaro.
            if (event.target.closest('[role="menuitem"]') && depth(event.target)) closeFrom(0, true);

            return;
        }
        // Su klavišu-modifikatoriumi nuoroda atidaroma naujame skirtuke, kaip įprasta.
        if (event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
        var panel = document.getElementById(trigger.getAttribute('data-pop-open'));
        if (!panel) return;

        event.preventDefault();
        var at = stack.map(function (entry) { return entry.panel; }).indexOf(panel);
        if (at >= 0) closeFrom(at, true);
        else open(trigger, panel);
    });

    // Nuspaudimas ir atleidimas, ne „click“: iOS jo nesiunčia paspaudus tuščią vietą, o slinkimas atšaukiamas.
    document.addEventListener('pointerdown', function (event) {
        swallow = false;
        pressed = stack.length > 0 && depth(event.target) < stack.length && !(wide.matches && event.target.closest('[data-pop-open]'));
    });
    document.addEventListener('pointercancel', function () { pressed = false; });
    document.addEventListener('pointerup', function (event) {
        if (!pressed) return;
        pressed = false;
        var from = depth(event.target);
        if (from >= stack.length) return;
        if (!wide.matches) {
            swallow = true;

            return closeFrom(from, true);
        }
        var trigger = stack[from].trigger;
        var lost = document.activeElement === document.body || depth(document.activeElement) > from;
        closeFrom(from, false);
        // Fokusas grąžinamas tik tada, kai paspaudimas jo niekur kitur nenunešė.
        if (lost) trigger.focus({ preventScroll: true });
    });

    // Tab klavišu išėjus iš lango, jis užsidaro.
    document.addEventListener('focusin', function (event) {
        var own = stack.some(function (entry) { return entry.trigger === event.target; });
        // Nuspaudus pelę šalia fokusas gaunamas anksčiau už atleidimą – tada uždaro pointerup, kitaip lapas
        // nesulaikytų paspaudimo.
        if (stack.length && !own && !pressed) closeFrom(depth(event.target), false);
    });

    // Gaudymo fazėje ant window: Esc atidarytame lange neturi pasiekti puslapio (nuimti žymėjimą, užverti peržiūrą).
    window.addEventListener('keydown', function (event) {
        if (!stack.length) return;

        if (event.key === 'Escape') {
            event.preventDefault();
            event.stopImmediatePropagation();

            return closeFrom(stack.length - 1, true);
        }

        var panel = stack[stack.length - 1].panel;
        if (panel.getAttribute('role') !== 'menu') return;
        // Tab meniu uždaro, o fokusas eina toliau nuo jo mygtuko.
        if (event.key === 'Tab') return closeFrom(0, true);

        var list = items(panel);
        var at = list.indexOf(document.activeElement);
        var next = { ArrowDown: at + 1, ArrowUp: at < 0 ? -1 : at - 1, Home: 0, End: -1 }[event.key];
        if (next !== undefined && list.length) {
            event.preventDefault();
            list[(next + list.length) % list.length].focus();
        } else if (event.key === ' ' && at >= 0 && list[at].tagName === 'A') {
            event.preventDefault();
            list[at].click();
        }
    }, true);

    // Pasikeitus ekranui: paslėpto ar už ekrano nuvažiavusio mygtuko langas užsidaro, kiti perstatomi.
    function replace(event) {
        // Paties lango slinkimas nieko nekeičia.
        if (event.type === 'scroll' && event.target !== document && depth(event.target)) return;

        var gone = stack.findIndex(function (entry) {
            var anchor = entry.trigger.getBoundingClientRect();

            return !entry.panel.getClientRects().length || !entry.trigger.getClientRects().length
                || (wide.matches && (anchor.bottom < 0 || anchor.top > window.innerHeight));
        });
        if (gone >= 0) closeFrom(gone, false);
        stack.forEach(place);
    }

    window.addEventListener('resize', replace);
    document.addEventListener('scroll', replace, true);
    // Grįžus „atgal“ puslapis iš atminties neturi rodyti atidaryto lango.
    window.addEventListener('pagehide', function () { closeFrom(0, false); });
})();
