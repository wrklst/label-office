// ==UserScript==
// @name         Label Office: Discogs drafts
// @namespace    https://labeloffice.org
// @version      {{ $version }}
// @description  Creates a draft on Discogs from a release in Label Office, with the Discogs account you are logged in with.
// @match        {{ $site }}/*
// @grant        GM_xmlhttpRequest
// @connect      discogs.com
// @connect      self
// @downloadURL  {{ $script }}
// @updateURL    {{ $script }}
// ==/UserScript==

// Discogs has no public way to add a release. This sends the internal request
// Discogs' own pages use, as the open-source Discogs Submitter does
// (https://github.com/denis-g/userscript-discogs-submitter, MIT), with the
// Discogs session of this browser. Discogs' API terms forbid using functions
// it does not document; Discogs can block the account or change the request.
// Nothing is published: the result is a draft the user checks and submits.
(function () {
    'use strict';

    const request = (options) =>
        new Promise((resolve, reject) =>
            GM_xmlhttpRequest({
                ...options,
                anonymous: false,
                timeout: 30000,
                onload: (response) =>
                    response.status >= 200 && response.status < 300
                        ? resolve(response)
                        : reject(new Error(String(response.status))),
                onerror: () => reject(new Error('network')),
                ontimeout: () => reject(new Error('timeout')),
            }),
        );

    // Strings only: they cross from the userscript to the page in every browser.
    const tell = (type, detail) =>
        document.dispatchEvent(new CustomEvent('label-office:discogs-' + type, { detail: JSON.stringify(detail) }));

    document.addEventListener('label-office:discogs-create', async (event) => {
        const draft = JSON.parse(event.detail);

        try {
            const form = new FormData();
            form.append('full_data', draft.full_data);
            form.append('sub_notes', draft.sub_notes);

            // Sent once, never retried: a retry after a slow answer could make a second draft.
            const created = await request({
                method: 'POST',
                url: 'https://www.discogs.com/submission/release/create',
                data: form,
                responseType: 'json',
            });
            const id = created.response && created.response.id;

            if (!id) {
                throw new Error('no-draft');
            }

            let cover = false;

            if (draft.cover_url) {
                try {
                    const image = await request({ method: 'GET', url: draft.cover_url, responseType: 'blob' });
                    const upload = new FormData();
                    upload.append('image', image.response, draft.cover_name || 'cover.jpg');
                    upload.append('pos', '1');
                    await request({ method: 'POST', url: 'https://www.discogs.com/release/' + id + '/images/upload', data: upload });
                    cover = true;
                } catch (error) {
                    // The draft stays; the cover is added by hand.
                }
            }

            tell('created', { id: id, cover: cover });
        } catch (error) {
            tell('failed', { reason: String(error && error.message) });
        }
    });

    document.documentElement.dataset.labelOfficeDiscogs = @json($version);
    tell('ready', { version: @json($version) });
})();
