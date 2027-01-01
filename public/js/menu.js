/*
 * Kabineto viršutinė eilutė (app/_nav). Įkeliamas prieš meniu, kad jis nemirktelėtų: data-menu sako, kad paskyros
 * meniu gali slėptis už mygtuko. Be JavaScript ar naršyklėje be popover meniu lieka matomas nuorodų eilute.
 */
if ('popover' in HTMLElement.prototype) document.documentElement.setAttribute('data-menu', '');
