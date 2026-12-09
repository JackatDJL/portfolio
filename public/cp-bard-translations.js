Statamic.booting(() => {
    const { h, Teleport } = Vue;
    const endpoint = () => Statamic.$config.get('cpUrl').replace(/\/$/, '') + '/translations';
    const headers = () => ({
        Accept: 'application/json',
        'Content-Type': 'application/json',
        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content ?? Statamic.$config.get('csrfToken'),
    });

    async function request(url, method = 'GET', body) {
        const response = await fetch(url, { method, headers: headers(), body: body && JSON.stringify(body) });
        const result = await response.json();
        if (!response.ok) throw new Error(result.message || 'Die Anfrage ist fehlgeschlagen.');
        return result;
    }

    async function revisionForSave(url, original, adoptPublication) {
        const latest = await request(url);
        if (latest.fingerprint !== original.fingerprint
            || JSON.stringify(latest.draft ?? latest.published) !== JSON.stringify(original.draft ?? original.published)) {
            throw new Error('Das Feld wurde zwischenzeitlich geändert. Bitte Übersetzung erneut öffnen.');
        }
        if (latest.publication !== original.publication) {
            original.publication = latest.publication;
            original.publication_changed = true;
            throw new Error('Die Veröffentlichung wurde geändert. Der eingegebene Text bleibt erhalten.');
        }
        if (original.publication_changed && !adoptPublication) {
            throw new Error('Bitte bestätige zuerst die neue Veröffentlichung als Grundlage für den Entwurf.');
        }
        return latest.revision;
    }

    function contentReference(value) {
        const [type, id] = String(value ?? '').split('::');
        if (!id) return null;
        return type === 'entry' ? 'entry--' + id : type === 'globals' ? 'global--' + id : null;
    }

    async function digest(text) {
        const bytes = await crypto.subtle.digest('SHA-256', new TextEncoder().encode(text));
        return Array.from(new Uint8Array(bytes), part => part.toString(16).padStart(2, '0')).join('');
    }

    function sourceBlockId(key) {
        const set = key.match(/^@(set-[a-zA-Z0-9_-]+)\//)?.[1];
        const block = key.match(/@([a-f0-9-]{36})\//g)?.at(-1)?.slice(1, -1);
        return set && block ? set + '/' + block : set ?? block ?? null;
    }

    function sourceSelector(id) {
        return id.split('/').map(part => '[data-portfolio-translation-id="' + CSS.escape(part) + '"]').join(' ');
    }

    Statamic.$components.register('PortfolioTranslationToolbar', {
        props: ['bard', 'editor', 'variant'],
        data: () => ({
            language: null,
            targets: [],
            menu: false,
            model: null,
            texts: {},
            confirmed: {},
            fingerprints: {},
            sourceOrder: {},
            alignmentFrame: null,
            split: null,
            splitId: crypto.randomUUID(),
            busy: false,
            message: '',
        }),
        computed: {
            reference() { return contentReference(this.bard?.publishContainer?.reference); },
            field() { return this.bard?.handle; },
            fieldUrl() { return endpoint() + '/' + [this.reference, this.language?.code, this.field].map(encodeURIComponent).join('/'); },
        },
        mounted() {
            this.editor?.on('update', this.updateSourceOrder);
            window.addEventListener('resize', this.queueAlignment);
        },
        updated() { this.queueAlignment(); },
        beforeUnmount() {
            this.editor?.off('update', this.updateSourceOrder);
            window.removeEventListener('resize', this.queueAlignment);
            this.close();
        },
        methods: {
            queueAlignment() {
                if (!this.split || this.alignmentFrame !== null) return;
                this.alignmentFrame = requestAnimationFrame(() => {
                    this.alignmentFrame = null;
                    this.alignRows();
                });
            },
            alignRows() {
                const panel = this.split.querySelector('.portfolio-translation-panel');
                const alignment = panel?.querySelector('[data-portfolio-alignment]')?.sheet;
                if (!alignment) return;

                const groups = new Map();
                for (const row of panel.querySelectorAll('.portfolio-translation-row')) {
                    row.style.removeProperty('margin-block-start');
                    const id = row.dataset.sourceBlock;
                    const block = id && this.editor.view.dom.querySelector(sourceSelector(id));
                    if (!block) continue;
                    if (!groups.has(id)) groups.set(id, { block, rows: [] });
                    groups.get(id).rows.push(row);
                }
                while (alignment.cssRules.length) alignment.deleteRule(0);

                for (const [id, { block, rows }] of groups) {
                    const first = rows[0];
                    const offset = block.getBoundingClientRect().top - first.getBoundingClientRect().top;
                    first.style.marginBlockStart = Math.max(0, offset) + 'px';
                    const height = rows.at(-1).getBoundingClientRect().bottom - first.getBoundingClientRect().top;
                    const selector = '[data-portfolio-translation-split="' + this.splitId + '"] '
                        + sourceSelector(id);
                    alignment.insertRule(selector + ' { --portfolio-translation-height: '
                        + Math.ceil(height + Math.max(0, -offset)) + 'px; }');
                }
            },
            updateSourceOrder() {
                this.editor.state.doc.forEach((node, offset) => {
                    if (node.type.name !== 'set' || !/^[a-zA-Z0-9_-]+$/.test(node.attrs.id ?? '')) return;
                    const element = this.editor.view.nodeDOM(offset);
                    if (element instanceof HTMLElement) element.dataset.portfolioTranslationId = 'set-' + node.attrs.id;
                });
                this.sourceOrder = Object.fromEntries(Array.from(
                    this.editor.view.dom.querySelectorAll('[data-portfolio-translation-id]'),
                    (node, index) => {
                        const id = node.dataset.portfolioTranslationId;
                        const set = node.parentElement.closest('[data-portfolio-translation-id^="set-"]');
                        return [set ? set.dataset.portfolioTranslationId + '/' + id : id, index];
                    },
                ));
            },
            close() {
                cancelAnimationFrame(this.alignmentFrame);
                this.alignmentFrame = null;
                this.split?.classList.remove('portfolio-translation-split');
                this.split?.removeAttribute('data-portfolio-translation-split');
                this.editor?.view.dom.querySelectorAll('[data-portfolio-source-status], [data-portfolio-translation-focus]')
                    .forEach(node => {
                        node.removeAttribute('data-portfolio-source-status');
                        node.removeAttribute('data-portfolio-translation-focus');
                    });
                this.split = null;
                this.language = null;
                this.model = null;
            },
            async run(action) {
                this.busy = true;
                this.message = '';
                try {
                    await action();
                } catch (error) {
                    this.message = error.message;
                } finally {
                    this.busy = false;
                }
            },
            async toggleMenu() {
                if (this.menu) {
                    this.menu = false;
                    return;
                }
                await this.run(async () => {
                    this.targets = (await request(endpoint() + '/languages')).targets;
                    this.menu = true;
                });
            },
            async choose(language) {
                this.menu = false;
                this.language = language;
                this.model = null;
                await this.run(() => this.reload());
                if (this.model) {
                    this.split = this.editor.view.dom.parentElement.parentElement;
                    this.split.classList.add('portfolio-translation-split');
                    this.split.setAttribute('data-portfolio-translation-split', this.splitId);
                    this.updateSourceOrder();
                }
            },
            async reload() {
                const state = await request(this.fieldUrl);
                this.texts = { ...(state.draft ?? state.published)?.translations };
                this.fingerprints = Object.fromEntries(await Promise.all(
                    Object.entries(state.text).map(async ([key, value]) => [key, await digest(value)]),
                ));
                this.model = state;
                this.confirmed = {};
            },
            async generate() {
                await this.run(async () => {
                    await request(endpoint() + '/draft', 'POST', {
                        reference: this.reference, field: this.field, locale: this.language.code,
                    });
                    await this.reload();
                    this.message = 'Entwurf erstellt.';
                });
            },
            async save(adoptPublication = false) {
                await this.run(async () => {
                    await request(this.fieldUrl, 'PATCH', {
                        revision: await revisionForSave(this.fieldUrl, this.model, adoptPublication),
                        source: this.model.fingerprint,
                        translations: this.texts,
                        publication: this.model.publication,
                        adopt_publication: adoptPublication,
                        confirmed: Object.keys(this.confirmed),
                    });
                    await this.reload();
                    this.message = 'Entwurf gespeichert.';
                });
            },
            async setPublished(published) {
                await this.run(async () => {
                    const url = endpoint() + '/' + [this.reference, this.language.code].map(encodeURIComponent).join('/');
                    await request(url, published ? 'POST' : 'DELETE', published ? { revision: this.model.revision } : undefined);
                    await this.reload();
                    this.message = published ? 'Sprachfassung veröffentlicht.' : 'Sprachfassung zurückgezogen.';
                });
            },
            sourceStyle() {
                const statusByBlock = new Map();
                const priority = { current: 0, stale: 1, missing: 2 };
                for (const key of Object.keys(this.model.text)) {
                    const id = sourceBlockId(key);
                    if (!id) continue;
                    const status = this.status(key);
                    const previous = statusByBlock.get(id);
                    if (!previous || priority[status] > priority[previous]) statusByBlock.set(id, status);
                }
                const colors = { current: '#15803d', stale: '#a16207', missing: '#b91c1c' };
                return Array.from(statusByBlock, ([id, status]) =>
                    '[data-portfolio-translation-split="' + this.splitId + '"] '
                    + sourceSelector(id) + ' { box-shadow: inset .2rem 0 ' + colors[status] + '; }'
                ).join('\n');
            },
            status(key) {
                if (!this.texts[key]?.trim()) return 'missing';
                const active = this.model.draft ?? this.model.published;
                if (this.confirmed[key]) return 'current';
                return active?.source_leaves?.[key] === this.fingerprints[key] ? 'current' : 'stale';
            },
            flag(code) {
                return h('span', { class: 'portfolio-language-flag', 'data-language': code, 'aria-hidden': 'true' });
            },
        },
        render() {
            if (!this.reference || this.variant === 'floating' || this.bard?.fieldPathKeys?.length > 1) return null;
            const label = this.language?.name ?? 'Deutsch';
            const missing = this.model && !Object.values(this.texts).some(value => value?.trim()) && !this.model.published;
            const toolbar = h('div', { class: 'portfolio-translation-toolbar' }, [
                missing && h('button', {
                    type: 'button', title: 'KI-Entwurf erstellen', 'aria-label': 'KI-Entwurf erstellen',
                    disabled: this.busy, onClick: this.generate,
                }, '✦'),
                h('button', {
                    type: 'button', 'aria-expanded': String(this.menu), 'aria-label': 'Übersetzung: ' + label,
                    disabled: this.busy, onClick: this.toggleMenu,
                }, ['→ ', this.flag(this.language?.code ?? 'de')]),
                this.menu && h('div', {
                    class: 'portfolio-translation-menu',
                    onKeydown: event => { if (event.key === 'Escape') this.menu = false; },
                }, [
                    h('button', { type: 'button', onClick: () => { this.menu = false; this.close(); } }, [this.flag('de'), ' Deutsch']),
                    ...this.targets.map(option => h('button', { type: 'button', onClick: () => this.choose(option) }, [this.flag(option.code), ' ' + option.name])),
                ]),
                !this.model && this.message && h('span', { role: 'status' }, this.message),
            ]);
            if (!this.model || !this.split) return toolbar;

            const descriptions = { missing: 'Fehlt', current: 'Aktuell', stale: 'Veraltet' };
            const sourceOrder = key => this.sourceOrder[sourceBlockId(key)] ?? Infinity;
            const rows = Object.entries(this.model.text)
                .sort(([left], [right]) => sourceOrder(left) - sourceOrder(right))
                .map(([key, source], index) => {
                const status = this.status(key);
                const id = 'translation-' + this.editor.instanceId + '-' + index;
                const block = sourceBlockId(key);
                const findSource = () => block && this.editor.view.dom.querySelector(sourceSelector(block));
                return h('div', { key, class: 'portfolio-translation-row', 'data-source-block': block }, [
                    h('label', { id }, descriptions[status] + ' · ' + source),
                    h('div', {
                        class: 'portfolio-translation-leaf', contenteditable: this.busy ? 'false' : 'plaintext-only',
                        role: 'textbox', 'aria-labelledby': id, 'aria-multiline': 'true',
                        'data-status': status, lang: this.language.code,
                        onInput: this.queueAlignment,
                        onFocus: () => findSource()?.setAttribute('data-portfolio-translation-focus', ''),
                        onBlur: event => {
                            findSource()?.removeAttribute('data-portfolio-translation-focus');
                            const value = event.currentTarget.innerText;
                            if (value !== (this.texts[key] ?? '')) this.confirmed[key] = true;
                            this.texts[key] = value;
                        },
                    }, this.texts[key] ?? ''),
                    status === 'stale' && h('button', {
                        type: 'button', onClick: () => { this.confirmed[key] = true; },
                    }, 'Geprüft'),
                ]);
            });
            return [toolbar, h(Teleport, { to: this.split }, h('section', {
                class: 'portfolio-translation-panel', 'aria-label': label,
            }, [
                h('style', this.sourceStyle()),
                h('style', { 'data-portfolio-alignment': '' }),
                ...rows,
                h('button', { type: 'button', disabled: this.busy, onClick: () => this.save() }, 'Entwurf speichern'),
                this.model.publication_changed && h('button', {
                    type: 'button', disabled: this.busy, onClick: () => this.save(true),
                }, 'Entwurf auf neue Veröffentlichung übernehmen'),
                this.model.revision && h('button', { type: 'button', disabled: this.busy, onClick: () => this.setPublished(true) }, 'Sprachfassung veröffentlichen'),
                this.model.published && h('button', { type: 'button', disabled: this.busy, onClick: () => this.setPublished(false) }, 'Veröffentlichung zurückziehen'),
                h('div', { role: 'status' }, this.busy ? 'Wird verarbeitet …' : this.message),
            ]))];
        },
    });

    Statamic.$bard.buttons(() => ({
        name: 'portfolioTranslation',
        component: 'PortfolioTranslationToolbar',
        condition: config => config.portfolio_i18n === true,
    }));

    for (const nativeType of ['text', 'textarea', 'grid']) {
        Statamic.$components.register('translated_' + nativeType + '-fieldtype', {
            mixins: [__STATAMIC__.core.FieldtypeMixin],
            data: () => ({ columns: [], active: null, opened: false, busy: false, message: '' }),
            computed: {
                reference() { return contentReference(this.publishContainer?.reference); },
            },
            methods: {
                url(code) {
                    return endpoint() + '/' + [this.reference, code, this.handle].map(encodeURIComponent).join('/');
                },
                async run(action) {
                    this.busy = true;
                    this.message = '';
                    try {
                        await action();
                    } catch (error) {
                        this.message = error.message;
                    } finally {
                        this.busy = false;
                    }
                },
                async load(option) {
                    const state = await request(this.url(option.code));
                    return {
                        ...option, state, confirmed: {}, values: { ...(state.draft ?? state.published)?.translations },
                        fingerprints: Object.fromEntries(await Promise.all(
                            Object.entries(state.text).map(async ([key, value]) => [key, await digest(value)]),
                        )),
                    };
                },
                async open() {
                    if (this.opened) {
                        this.opened = false;
                        return;
                    }
                    await this.run(async () => {
                        const { targets } = await request(endpoint() + '/languages');
                        this.columns = await Promise.all(targets.map(option => this.load(option)));
                        this.active = this.columns[0]?.code;
                        this.opened = this.columns.length > 0;
                    });
                },
                async refresh(column) {
                    this.columns.splice(this.columns.indexOf(column), 1, await this.load(column));
                },
                async generate() {
                    const column = this.columns.find(option => option.code === this.active);
                    if (!column || Object.values(column.values).some(value => value?.trim())) return;
                    await this.run(async () => {
                        await request(endpoint() + '/draft', 'POST', {
                            reference: this.reference, field: this.handle, locale: column.code,
                        });
                        await this.refresh(column);
                        this.message = 'Entwurf erstellt.';
                    });
                },
                async save(column, adoptPublication = false) {
                    await this.run(async () => {
                        await request(this.url(column.code), 'PATCH', {
                            revision: await revisionForSave(this.url(column.code), column.state, adoptPublication),
                            source: column.state.fingerprint,
                            translations: column.values,
                            publication: column.state.publication,
                            adopt_publication: adoptPublication,
                            confirmed: Object.keys(column.confirmed),
                        });
                        await this.refresh(column);
                        this.message = 'Entwurf gespeichert.';
                    });
                },
                async publish(column, visible) {
                    await this.run(async () => {
                        const url = endpoint() + '/' + [this.reference, column.code].map(encodeURIComponent).join('/');
                        await request(url, visible ? 'POST' : 'DELETE', visible ? { revision: column.state.revision } : undefined);
                        await this.refresh(column);
                        this.message = visible ? 'Sprachfassung veröffentlicht.' : 'Veröffentlichung zurückgezogen.';
                    });
                },
            },
            render() {
                const native = h(Vue.resolveComponent(nativeType + '-fieldtype'), {
                    ...this.$props, config: { ...this.config, type: nativeType },
                    onUpdate: this.update, onUpdateMeta: this.updateMeta,
                });
                if (!this.reference || this.readOnly) return native;

                const column = this.columns.find(option => option.code === this.active);
                const canGenerate = column && !column.state.published && !Object.values(column.values).some(value => value?.trim());
                return h('div', [
                    h('button', {
                        type: 'button', class: 'portfolio-translation-toggle',
                        'aria-expanded': String(this.opened), disabled: this.busy, onClick: this.open,
                    }, 'Übersetzungen'),
                    h('div', { class: this.opened ? 'portfolio-global-translation' : null }, [
                        h('div', { class: 'portfolio-global-translation__source' }, [native]),
                        this.opened && h('button', {
                            type: 'button', class: 'portfolio-global-translation__divider',
                            disabled: this.busy || !canGenerate, onClick: this.generate,
                            'aria-label': 'KI-Entwurf erstellen: ' + (column?.name ?? ''),
                        }, [h('span', { class: 'portfolio-global-translation__arrow' }, '→'), h('span', { class: 'portfolio-global-translation__sparkle' }, '✦')]),
                        this.opened && h('div', { class: 'portfolio-global-translation__languages' },
                            this.columns.map(option => h('section', {
                                key: option.code, lang: option.code, class: 'portfolio-global-translation__column',
                                onFocusin: () => { this.active = option.code; },
                            }, [
                                h('button', {
                                    type: 'button', 'aria-pressed': String(this.active === option.code),
                                    onClick: () => { this.active = option.code; },
                                }, [h('span', {
                                    class: 'portfolio-language-flag', 'data-language': option.code, 'aria-hidden': 'true',
                                }), ' ' + option.name]),
                                ...Object.entries(option.state.text).map(([key, source]) => {
                                    const saved = option.state.draft ?? option.state.published;
                                    const current = option.confirmed[key] || saved?.source_leaves?.[key] === option.fingerprints[key];
                                    const status = !option.values[key]?.trim() ? 'Fehlt' : current ? 'Aktuell' : 'Veraltet';
                                    return h('label', { key }, [
                                        h('span', status + (nativeType === 'grid' ? ' · ' + source : '')),
                                        h(nativeType === 'textarea' ? 'textarea' : 'input', {
                                            value: option.values[key] ?? '', disabled: this.busy,
                                            onInput: event => { option.values[key] = event.target.value; option.confirmed[key] = true; },
                                        }),
                                        status === 'Veraltet' && h('button', {
                                            type: 'button', onClick: () => { option.confirmed[key] = true; },
                                        }, 'Geprüft'),
                                    ]);
                                }),
                                h('button', { type: 'button', disabled: this.busy, onClick: () => this.save(option) }, 'Entwurf speichern'),
                                option.state.publication_changed && h('button', {
                                    type: 'button', disabled: this.busy, onClick: () => this.save(option, true),
                                }, 'Entwurf auf neue Veröffentlichung übernehmen'),
                                option.state.revision && h('button', { type: 'button', disabled: this.busy, onClick: () => this.publish(option, true) }, 'Veröffentlichen'),
                                option.state.published && h('button', { type: 'button', disabled: this.busy, onClick: () => this.publish(option, false) }, 'Zurückziehen'),
                            ]))),
                    ]),
                    h('div', { role: 'status' }, this.busy ? 'Wird verarbeitet …' : this.message),
                ]);
            },
        });
    }

    Statamic.$bard.addExtension(({ bard, tiptap }) => {
        if (!bard.config.portfolio_i18n) return [];

        const blockTypes = ['paragraph', 'heading', 'listItem', 'blockquote', 'tableCell', 'tableHeader'];
        const { Extension } = tiptap.core;
        const { Plugin } = tiptap.pm.state;

        return Extension.create({
            name: 'portfolioTranslationIds',

            addGlobalAttributes() {
                return [{
                    types: blockTypes,
                    attributes: {
                        translationId: {
                            default: null,
                            renderHTML: attributes => attributes.translationId
                                ? { 'data-portfolio-translation-id': attributes.translationId }
                                : {},
                            keepOnSplit: false,
                        },
                    },
                }];
            },

            onCreate() {
                this.editor.view.dispatch(this.editor.state.tr.setMeta('portfolioTranslationInit', true));
            },

            addProseMirrorPlugins() {
                return [new Plugin({
                    appendTransaction(transactions, previous, current) {
                        if (!transactions.some(transaction => transaction.docChanged || transaction.getMeta('portfolioTranslationInit'))) return null;

                        // If a copy was pasted before its original, preserve the identity
                        // at the original node's mapped position.
                        const originals = new Map();
                        previous.doc.descendants((node, position) => {
                            const id = node.attrs.translationId;
                            if (!id) return;
                            let mapped = position;
                            for (const transaction of transactions) {
                                mapped = transaction.mapping.map(mapped, 1);
                            }
                            if (current.doc.nodeAt(mapped)?.attrs.translationId === id) {
                                originals.set(id, mapped);
                            }
                        });

                        const seen = new Set();
                        const update = current.tr;
                        current.doc.descendants((node, position) => {
                            if (!blockTypes.includes(node.type.name)) return;
                            const id = node.attrs.translationId;
                            if (id && !seen.has(id) && (!originals.has(id) || originals.get(id) === position)) {
                                seen.add(id);
                                return;
                            }

                            const replacement = crypto.randomUUID();
                            seen.add(replacement);
                            update.setNodeMarkup(position, undefined, { ...node.attrs, translationId: replacement });
                        });

                        return update.docChanged ? update : null;
                    },
                })];
            },
        });
    });
});
