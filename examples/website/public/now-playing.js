// Fills every element that has a data-now-playing attribute, and keeps it up to date.
// The names come from outside, so they are only ever added as text, never as HTML.
const address = new URL('now-playing.php', document.currentScript.src);

function element(name, properties) {
    return Object.assign(document.createElement(name), properties);
}

function show(song) {
    const parts = [];

    if (song === null) {
        parts.push(element('p', { textContent: 'You are listening to our live stream.' }));
    } else {
        if (song.artwork !== null) {
            parts.push(element('img', { src: song.artwork, alt: '', width: 120, height: 120 }));
        }

        parts.push(element('strong', { textContent: song.title }));

        if (song.artist !== null) {
            parts.push(element('span', { textContent: song.artist }));
        }

        for (const link of song.links) {
            parts.push(element('a', { href: link.url, textContent: link.name, rel: 'noopener' }));
        }
    }

    for (const place of document.querySelectorAll('[data-now-playing]')) {
        place.replaceChildren(...parts.map((part) => part.cloneNode(true)));
    }
}

let shown;

async function refresh() {
    try {
        const response = await fetch(address);

        if (!response.ok) {
            throw new Error(`The server answered ${response.status}.`);
        }

        const text = await response.text();

        // Only when something changed, so that screen readers do not repeat it.
        if (text !== shown) {
            show(JSON.parse(text));
            shown = text;
        }
    } catch (error) {
        // Keep what is shown, and try again the next time.
        console.warn('Now playing could not be refreshed.', error);
    }

    setTimeout(refresh, 15000);
}

refresh();
