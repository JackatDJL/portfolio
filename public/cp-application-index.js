(() => {
    const instances = new WeakMap();

    const bind = (root) => {
    if (instances.has(root) || !root.isConnected) return;
    const controller = new AbortController();
    instances.set(root, { dispose: () => controller.abort() });

    const labels = {
        draft: 'Entwurf',
        ready: 'Bereit',
        sent: 'Versendet',
        interview: 'Gespräch',
        accepted: 'Zusage',
        rejected: 'Absage',
        withdrawn: 'Zurückgezogen',
    };
    const statusOrder = ['draft', 'ready', 'sent', 'interview', 'accepted', 'rejected', 'withdrawn'];
    const icons = {
        draft: '<path d="M7 3.75h7l4 4v12.5H7z"></path><path d="M14 3.75v4h4M10 12h5M10 15.5h5"></path>',
        ready: '<path d="m5.5 12.5 4.1 4.1 9-9"></path>',
        sent: '<path d="m21 3-7.4 18-3.8-7.8L2 9.5 21 3Z"></path><path d="m9.8 13.2 5-5"></path>',
        interview: '<path d="M8 7H4V3M4.5 7A8 8 0 0 1 19 5l1 2M16 17h4v4m-.5-4A8 8 0 0 1 5 19l-1-2"></path>',
        accepted: '<path d="m5.5 12.5 4.1 4.1 9-9"></path>',
        rejected: '<path d="m7 7 10 10M17 7 7 17"></path>',
        withdrawn: '<path d="M12 3.5a8.5 8.5 0 1 0 8.5 8.5A8.5 8.5 0 0 0 12 3.5Z"></path><path d="m6 18 12-12"></path>',
        overdue: '<circle cx="12" cy="13" r="7.5"></circle><path d="M12 9v4l2.5 1.5M9 2.5h6M12 2.5V5M18 7l1.5-1.5"></path>',
    };
    const collator = new Intl.Collator('de', { numeric: true, sensitivity: 'base' });
    const rows = root.querySelector('[data-rows]');
    const search = root.querySelector('[data-search]');
    const filter = root.querySelector('[data-status-filter]');
    const message = root.querySelector('[data-message]');
    const count = root.querySelector('[data-count]');
    const tableWrap = root.querySelector('[data-table-wrap]');
    const empty = root.querySelector('[data-empty]');
    const retry = root.querySelector('[data-retry]');
    let applications = [];
    let loaded = false;
    let sortKey = 'status';
    let sortDirection = 1;

    const svg = (name) => {
        const element = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
        element.setAttribute('viewBox', '0 0 24 24');
        element.setAttribute('aria-hidden', 'true');
        element.setAttribute('focusable', 'false');
        element.innerHTML = icons[name] || icons.withdrawn;
        return element;
    };

    const dateText = (date) => {
        if (!date) return '';
        const parsed = new Date(`${date}T00:00:00`);
        if (Number.isNaN(parsed.getTime())) return '';
        return new Intl.DateTimeFormat('de-DE', { day: '2-digit', month: 'short', year: 'numeric' }).format(parsed);
    };

    const statusName = (application) => {
        if (application.status === 'sent' && application.overdue) return 'Keine Antwort seit zwei Wochen';
        return labels[application.status] || 'Unbekannt';
    };

    const statusCell = (application) => {
        const overdue = application.status === 'sent' && application.overdue;
        const status = document.createElement('span');
        status.className = 'app-application-index__status';
        status.setAttribute('role', 'img');
        status.setAttribute('aria-label', statusName(application));
        status.title = overdue
            ? `Seit ${application.waiting_days} Tagen ohne Antwort`
            : (labels[application.status] || 'Unbekannter Status');

        const finalStatuses = ['interview', 'accepted', 'rejected', 'withdrawn'];
        const finalStatus = finalStatuses.includes(application.status) ? application.status : null;
        const currentStep = finalStatus ? 3 : ({ draft: 0, ready: 1, sent: 2 }[application.status] ?? 0);
        const steps = [
            { name: 'draft', icon: 'draft' },
            { name: 'ready', icon: 'ready' },
            { name: 'sent', icon: overdue ? 'overdue' : 'sent' },
            { name: 'response', icon: finalStatus },
        ];

        steps.forEach((step, index) => {
            const item = document.createElement('span');
            item.className = 'app-application-index__step';
            if (index < currentStep) item.classList.add('app-application-index__step--complete');
            if (index === currentStep) {
                item.classList.add('app-application-index__step--current');
                if (index === 1) item.classList.add('app-application-index__step--ready');
                if (index === 2) item.classList.add(overdue
                    ? 'app-application-index__step--overdue'
                    : 'app-application-index__step--sent');
                if (index === 3 && finalStatus) item.classList.add(`app-application-index__step--${finalStatus}`);
            }
            if (index > currentStep) item.classList.add('app-application-index__step--upcoming');
            if (index > 0 && index <= currentStep) item.classList.add('app-application-index__step--connected');

            const circle = document.createElement('span');
            circle.className = 'app-application-index__step-circle';
            if (step.icon) circle.append(svg(step.icon));
            item.append(circle);
            status.append(item);
        });

        return status;
    };

    const appendCellText = (row, value, className = '') => {
        const cell = document.createElement('td');
        if (className) cell.className = className;
        cell.textContent = value || '–';
        row.append(cell);
        return cell;
    };

    const renderRows = () => {
        if (!loaded) return;
        const query = search.value.trim().toLocaleLowerCase('de-DE');
        const selectedStatus = filter.value;
        const visible = applications.filter((application) => {
            const matchesStatus = selectedStatus === 'all'
                || (selectedStatus === 'overdue' ? application.overdue : application.status === selectedStatus);
            const haystack = [application.reference, application.organisation, application.position, application.cv]
                .join(' ')
                .toLocaleLowerCase('de-DE');
            return matchesStatus && (!query || haystack.includes(query));
        });

        visible.sort((first, second) => {
            if (sortKey === 'status') {
                const rank = statusOrder.indexOf(first.status) - statusOrder.indexOf(second.status);
                if (rank !== 0) return rank * sortDirection;
                if (first.status === 'sent' && first.overdue !== second.overdue) return first.overdue ? -1 : 1;
                const dateOrder = (first.last_correspondence?.date || '').localeCompare(second.last_correspondence?.date || '');
                if (dateOrder !== 0) return dateOrder;
                return collator.compare(first.reference, second.reference);
            }

            const firstValue = sortKey === 'last_correspondence'
                ? first.last_correspondence?.date || ''
                : (first[sortKey] || '');
            const secondValue = sortKey === 'last_correspondence'
                ? second.last_correspondence?.date || ''
                : (second[sortKey] || '');
            if (!firstValue && secondValue) return 1;
            if (firstValue && !secondValue) return -1;
            return collator.compare(String(firstValue), String(secondValue)) * sortDirection;
        });

        rows.replaceChildren();
        visible.forEach((application) => {
            const row = document.createElement('tr');

            const reference = document.createElement('th');
            reference.scope = 'row';
            const link = document.createElement('a');
            link.href = application.edit_url;
            link.textContent = application.reference || 'Ohne Referenz';
            reference.append(link);
            row.append(reference);

            appendCellText(row, application.organisation);
            appendCellText(row, application.position);

            const correspondence = document.createElement('td');
            if (application.last_correspondence) {
                const date = document.createElement('span');
                date.className = 'app-application-index__date';
                date.textContent = dateText(application.last_correspondence.date) || 'Datum nicht verfügbar';
                correspondence.append(date);
                const direction = document.createElement('small');
                direction.textContent = application.last_correspondence.direction === 'incoming' ? 'Antwort' : (application.last_correspondence.direction === 'outgoing' ? 'Gesendet' : 'Richtung unbekannt');
                correspondence.append(direction);
            } else {
                correspondence.textContent = 'Noch keine Korrespondenz';
                correspondence.className = 'app-application-index__muted';
            }
            row.append(correspondence);

            appendCellText(row, application.cv);
            const status = document.createElement('td');
            status.append(statusCell(application));
            row.append(status);
            rows.append(row);
        });

        empty.hidden = visible.length > 0;
        count.textContent = visible.length === applications.length
            ? `${applications.length} ${applications.length === 1 ? 'Bewerbung' : 'Bewerbungen'}`
            : `${visible.length} von ${applications.length} Bewerbungen`;
        tableWrap.hidden = false;
        message.hidden = true;
    };

    const load = async () => {
        loaded = false;
        retry.hidden = true;
        message.hidden = false;
        message.textContent = 'Lade Bewerbungen …';
        try {
            const response = await fetch(root.dataset.url, {
                headers: { Accept: 'application/json' },
                cache: 'no-store',
                signal: controller.signal,
            });
            if (!response.ok) throw new Error('Bewerbungen konnten nicht geladen werden.');
            const data = await response.json();
            applications = Array.isArray(data.applications) ? data.applications : [];
            loaded = true;
            renderRows();
        } catch (error) {
            if (error.name === 'AbortError') return;
            tableWrap.hidden = true;
            message.textContent = error.message || 'Bewerbungen konnten nicht geladen werden.';
            retry.hidden = false;
        }
    };

    root.querySelectorAll('[data-sort]').forEach((button) => {
        button.addEventListener('click', () => {
            const nextKey = button.dataset.sort;
            if (nextKey === sortKey) sortDirection *= -1;
            else {
                sortKey = nextKey;
                sortDirection = 1;
            }
            root.querySelectorAll('[data-heading]').forEach((heading) => {
                const active = heading.dataset.heading === sortKey;
                heading.setAttribute('aria-sort', active ? (sortDirection === 1 ? 'ascending' : 'descending') : 'none');
                const indicator = heading.querySelector('[data-sort] span');
                if (indicator) indicator.textContent = active ? (sortDirection === 1 ? '↑' : '↓') : '';
            });
            renderRows();
        });
    });

    search.addEventListener('input', renderRows);
    filter.addEventListener('change', renderRows);
    retry.addEventListener('click', load);
    load();
    };

    const scan = (node) => {
        if (node.nodeType !== Node.ELEMENT_NODE) return;
        if (node.matches('[data-application-index]')) bind(node);
        node.querySelectorAll('[data-application-index]').forEach(bind);
    };
    const dispose = (node) => {
        if (node.nodeType !== Node.ELEMENT_NODE) return;
        if (node.matches('[data-application-index]')) instances.get(node)?.dispose();
        node.querySelectorAll('[data-application-index]').forEach((root) => instances.get(root)?.dispose());
    };

    new MutationObserver((records) => records.forEach((record) => {
        record.addedNodes.forEach(scan);
        record.removedNodes.forEach(dispose);
    })).observe(document.documentElement, { childList: true, subtree: true });
    scan(document.documentElement);
})();
