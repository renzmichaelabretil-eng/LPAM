document.querySelectorAll('[data-confirm]').forEach(button => button.addEventListener('click', event => { if (!confirm(button.dataset.confirm)) event.preventDefault(); }));

// Every same-origin form submission carries the session-bound CSRF token.
document.querySelectorAll('form[method="post"]').forEach(form => {
    if (!form.querySelector('input[name="csrf_token"]') && window.csrfToken) {
        const input = document.createElement('input');
        input.type = 'hidden';
        input.name = 'csrf_token';
        input.value = window.csrfToken;
        form.prepend(input);
    }
});

document.querySelectorAll('[data-password-toggle]').forEach(button => button.addEventListener('click', () => {
    const input = document.querySelector(button.dataset.passwordToggle);
    if (!input) return;
    const showing = input.type === 'text';
    input.type = showing ? 'password' : 'text';
    button.textContent = showing ? 'Show' : 'Hide';
    button.setAttribute('aria-label', showing ? 'Show password' : 'Hide password');
}));

const soundtrackButton = document.querySelector('[data-soundtrack-toggle]');
if (soundtrackButton) {
    const soundtrack = document.getElementById(soundtrackButton.getAttribute('aria-controls'));
    const updateSoundtrackButton = () => {
        const playing = !soundtrack.paused && !soundtrack.ended;
        const label = playing ? 'Pause official meet soundtrack' : 'Play official meet soundtrack';
        soundtrackButton.classList.toggle('is-playing', playing);
        soundtrackButton.setAttribute('aria-label', label);
        soundtrackButton.title = label;
    };
    const setLoading = loading => soundtrackButton.classList.toggle('is-loading', loading);
    let userPaused = false;
    // Browsers block sound until the visitor interacts with the page, so if autoplay is refused,
    // start the soundtrack on the first tap, click, or key press anywhere on the page.
    const unlockEvents = ['pointerdown', 'keydown', 'touchstart'];
    const startOnInteraction = event => {
        unlockEvents.forEach(name => document.removeEventListener(name, startOnInteraction, true));
        if (userPaused || soundtrackButton.contains(event.target)) return;
        playSoundtrack();
    };
    const playSoundtrack = () => {
        setLoading(soundtrack.readyState < 3);
        return soundtrack.play().catch(() => {
            setLoading(false);
            updateSoundtrackButton();
            if (!userPaused) unlockEvents.forEach(name => document.addEventListener(name, startOnInteraction, { capture: true, passive: true }));
        });
    };
    ['playing', 'pause', 'ended', 'error'].forEach(event => soundtrack.addEventListener(event, () => { setLoading(false); updateSoundtrackButton(); }));
    soundtrack.addEventListener('waiting', () => { if (!soundtrack.paused) setLoading(true); });
    soundtrackButton.addEventListener('click', () => {
        if (soundtrack.paused || soundtrack.ended) { userPaused = false; playSoundtrack(); }
        else { userPaused = true; soundtrack.pause(); }
    });
    soundtrackButton.hidden = false;
    playSoundtrack();
}

const resultEntry = document.querySelector('[data-result-entry]');
if (resultEntry) {
    const errorNotice = resultEntry.querySelector('[data-result-error]');
    const submitButtons = resultEntry.querySelectorAll('button[name="action"]');
    resultEntry.querySelectorAll('.photo-capture').forEach(panel => {
        const inputs = [...panel.querySelectorAll('input[type="file"]')];
        const fileName = panel.querySelector('[data-result-photo-name]');
        inputs.forEach(input => input.addEventListener('change', () => {
            if (input.files.length) {
                inputs.filter(other => other !== input).forEach(other => { other.value = ''; });
            }
            const selected = inputs.find(other => other.files.length);
            fileName.textContent = selected ? selected.files[0].name : 'JPG, PNG, or WebP';
        }));
    });
    resultEntry.addEventListener('submit', async event => {
        if (!event.submitter) return;
        event.preventDefault();
        const data = new FormData(resultEntry);
        data.set('action', event.submitter.value);
        errorNotice.hidden = true;
        submitButtons.forEach(button => { button.disabled = true; });
        try {
            const response = await fetch(resultEntry.getAttribute('action') || window.location.href, {
                method: 'POST',
                headers: { Accept: 'application/json' },
                body: data,
            });
            if (!response.headers.get('Content-Type')?.includes('application/json')) {
                if (response.status === 413) throw new Error('The photos exceed the upload limit. Choose smaller photos and try again.');
                if (response.status === 403 || response.redirected) throw new Error('Your session or access has changed. Sign in again in another tab before retrying.');
                throw new Error('The server did not return a save confirmation. Check the results desk before retrying.');
            }
            const result = await response.json();
            if (response.ok && result.redirect) {
                window.location.assign(result.redirect);
                return;
            }
            throw new Error(result.error || 'The result could not be saved. Please try again.');
        } catch (error) {
            errorNotice.textContent = error instanceof TypeError
                ? 'The connection was interrupted. Your entries are still here. Check the results desk before retrying.'
                : error.message;
            errorNotice.hidden = false;
            errorNotice.scrollIntoView({ block: 'nearest' });
            submitButtons.forEach(button => { button.disabled = false; });
        }
    });
}

// Reusable administrator CRUD dialogs.
const administratorModal = document.getElementById('administrator-modal');
const deleteAdministratorModal = document.getElementById('delete-administrator-modal');
document.querySelectorAll('[data-modal-close]').forEach(button => button.addEventListener('click', () => button.closest('dialog')?.close()));

const winnerDetailsModal = document.getElementById('winner-details-modal');
if (winnerDetailsModal) {
    const title = winnerDetailsModal.querySelector('#winner-details-title');
    const medal = winnerDetailsModal.querySelector('[data-winner-medal-label]');
    const fields = winnerDetailsModal.querySelectorAll('[data-winner-field]');
    const photo = winnerDetailsModal.querySelector('[data-winner-photo]');
    const thumbnail = photo.querySelector('img');
    document.querySelectorAll('[data-winner-details]').forEach(button => {
        button.addEventListener('click', () => {
            const details = JSON.parse(button.dataset.winnerDetails);
            winnerDetailsModal.dataset.medal = details.medal;
            title.textContent = details.name;
            medal.textContent = details.medalLabel;
            fields.forEach(row => {
                const value = details[row.dataset.winnerField];
                row.hidden = !value;
                const detail = row.querySelector('dd');
                if (Array.isArray(value)) {
                    const list = document.createElement('ul');
                    list.className = 'winner-athletes';
                    value.forEach(name => {
                        const item = document.createElement('li');
                        item.textContent = name;
                        list.append(item);
                    });
                    detail.replaceChildren(list);
                } else {
                    detail.textContent = value ?? '';
                }
            });
            photo.hidden = !details.photo;
            if (details.photo) {
                photo.href = details.photo;
                thumbnail.src = details.photo;
                thumbnail.alt = `Photo of ${details.name}`;
            } else {
                photo.removeAttribute('href');
                thumbnail.removeAttribute('src');
            }
            winnerDetailsModal.showModal();
        });
    });
    winnerDetailsModal.addEventListener('click', event => {
        if (event.target !== winnerDetailsModal) return;
        const bounds = winnerDetailsModal.getBoundingClientRect();
        if (event.clientX < bounds.left || event.clientX > bounds.right
            || event.clientY < bounds.top || event.clientY > bounds.bottom) winnerDetailsModal.close();
    });
}

// Public winner photo viewer.
const resultPhotoModal = document.getElementById('result-photo-modal');
if (resultPhotoModal && typeof resultPhotoModal.showModal === 'function') {
    const image = resultPhotoModal.querySelector('#result-modal-image');
    document.querySelectorAll('[data-result-photo]').forEach(link => {
        link.addEventListener('click', event => {
            if (event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
            event.preventDefault();
            image.src = link.href;
            image.alt = link.querySelector('img').alt;
            resultPhotoModal.showModal();
        });
    });
    resultPhotoModal.addEventListener('click', event => {
        if (event.target === resultPhotoModal) resultPhotoModal.close();
    });
}

// Search, paging, and show/hide controls for public content lists.
document.querySelectorAll('[data-content-controls]').forEach(controls => {
    const list = document.querySelector(controls.dataset.target);
    if (!list) return;
    const items = Array.from(list.querySelectorAll(controls.dataset.item));
    const search = controls.querySelector('input[type="search"]');
    const toggle = controls.querySelector('[data-list-toggle]');
    const count = controls.querySelector('[data-content-count]');
    const pageSize = parseInt(controls.dataset.pageSize, 10) || 8;
    const pagination = document.createElement('nav');
    pagination.className = 'pagination';
    pagination.setAttribute('aria-label', 'List pages');
    controls.insertAdjacentElement('afterend', pagination);
    let page = 1;
    let open = true;

    const render = () => {
        const term = (search?.value || '').trim().toLowerCase();
        const matched = items.filter(item => item.textContent.toLowerCase().includes(term));
        const pages = Math.max(1, Math.ceil(matched.length / pageSize));
        page = Math.min(page, pages);
        list.hidden = !open;
        pagination.hidden = !open || pages <= 1;
        items.forEach(item => { item.hidden = !open || !matched.includes(item) || matched.indexOf(item) < (page - 1) * pageSize || matched.indexOf(item) >= page * pageSize; });
        if (count) count.textContent = open ? `${matched.length} item${matched.length === 1 ? '' : 's'} shown` : 'List hidden';
        if (toggle) {
            toggle.textContent = open ? `Hide ${toggle.dataset.label || 'list'}` : `Show ${toggle.dataset.label || 'list'}`;
            toggle.setAttribute('aria-expanded', String(open));
        }
        pagination.replaceChildren();
        if (!pagination.hidden) {
            const addButton = (label, target, disabled = false, active = false) => {
                const button = document.createElement('button');
                button.type = 'button'; button.textContent = label; button.disabled = disabled; button.classList.toggle('active', active);
                button.addEventListener('click', () => { page = target; render(); list.scrollIntoView({ behavior: 'smooth', block: 'start' }); });
                pagination.append(button);
            };
            addButton('Previous', page - 1, page === 1);
            for (let number = 1; number <= pages; number++) addButton(String(number), number, false, number === page);
            addButton('Next', page + 1, page === pages);
        }
    };
    search?.addEventListener('input', () => { page = 1; render(); });
    controls.querySelector('[data-search-button]')?.addEventListener('click', () => { page = 1; render(); });
    toggle?.addEventListener('click', () => { open = !open; render(); });
    render();
});
const administratorRole = administratorModal?.querySelector('#administrator-role');
const administratorSport = administratorModal?.querySelector('#administrator-sport');
const administratorArea = administratorModal?.querySelector('#administrator-area');
const applyAdministratorRole = () => {
    const role = administratorRole.value;
    administratorSport.required = role === 'sport_admin';
    administratorArea.required = role === 'area_coordinator';
};
administratorRole?.addEventListener('change', applyAdministratorRole);

document.querySelectorAll('[data-admin-modal]').forEach(button => button.addEventListener('click', () => {
    if (!administratorModal) return;
    const edit = button.dataset.adminModal === 'edit';
    administratorModal.querySelector('#administrator-action').value = edit ? 'update' : 'create';
    administratorModal.querySelector('#administrator-id').value = edit ? button.dataset.id : '';
    administratorModal.querySelector('#administrator-name').value = edit ? button.dataset.name : '';
    administratorModal.querySelector('#administrator-email').value = edit ? button.dataset.email : '';
    administratorRole.value = edit ? button.dataset.role : 'sport_admin';
    administratorSport.value = edit ? button.dataset.sport : '';
    if (administratorArea) administratorArea.value = edit ? (button.dataset.area || '') : '';
    applyAdministratorRole();
    const password = administratorModal.querySelector('#administrator-password');
    password.value = '';
    password.type = 'password';
    const passwordToggle = administratorModal.querySelector('[data-password-toggle]');
    if (passwordToggle) {
        passwordToggle.textContent = 'Show';
        passwordToggle.setAttribute('aria-label', 'Show password');
    }
    password.required = !edit;
    administratorModal.querySelector('#administrator-kicker').textContent = edit ? 'Account settings' : 'New account';
    administratorModal.querySelector('#administrator-title').textContent = edit ? 'Edit administrator' : 'Create administrator';
    administratorModal.querySelector('#administrator-help').textContent = edit ? 'Leave the password blank to keep the current password.' : 'Create the account, then share the temporary password privately.';
    administratorModal.querySelector('#administrator-password-label').textContent = edit ? 'New password (optional)' : 'Temporary password';
    administratorModal.querySelector('#administrator-submit').textContent = edit ? 'Save changes' : 'Create administrator';
    administratorModal.showModal();
}));
document.querySelectorAll('[data-admin-delete]').forEach(button => button.addEventListener('click', () => {
    if (!deleteAdministratorModal) return;
    deleteAdministratorModal.querySelector('#delete-administrator-id').value = button.dataset.adminDelete;
    deleteAdministratorModal.querySelector('#delete-administrator-name').textContent = button.dataset.name;
    deleteAdministratorModal.showModal();
}));

const sportModal = document.getElementById('sport-modal');
document.querySelectorAll('[data-sport-modal]').forEach(button => button.addEventListener('click', () => {
    if (!sportModal) return;
    const edit = button.dataset.sportModal === 'edit';
    sportModal.querySelector('#sport-action').value = edit ? 'update_sport' : 'sport';
    sportModal.querySelector('#sport-id').value = edit ? button.dataset.id : '';
    sportModal.querySelector('#sport-name').value = edit ? button.dataset.name : '';
    sportModal.querySelector('#sport-icon').value = edit ? button.dataset.icon : '🏅';
    sportModal.querySelector('#sport-coordinator').value = edit ? button.dataset.coordinator : '';
    sportModal.querySelector('#sport-description').value = edit ? button.dataset.description : '';
    sportModal.querySelector('#sport-kicker').textContent = edit ? 'Sport settings' : 'New sport';
    sportModal.querySelector('#sport-title').textContent = edit ? 'Edit sport' : 'Add sport';
    sportModal.querySelector('#sport-submit').textContent = edit ? 'Save changes' : 'Add sport';
    sportModal.showModal();
}));

const eventModal = document.getElementById('event-modal');
document.querySelectorAll('[data-event-modal]').forEach(button => button.addEventListener('click', () => {
    if (!eventModal) return;
    const edit = button.dataset.eventModal === 'edit';
    const form = eventModal.querySelector('form');
    const status = form.elements.namedItem('status');
    status.querySelector('[data-existing-event-status]')?.remove();
    form.reset();
    eventModal.querySelector('#event-action').value = edit ? 'update_event' : 'event';
    eventModal.querySelector('#event-id').value = edit ? button.dataset.id : '';
    eventModal.querySelector('#event-sport').value = edit ? button.dataset.sport : '';
    eventModal.querySelector('#event-name').value = edit ? button.dataset.name : '';
    eventModal.querySelector('#event-division').value = edit ? button.dataset.division : '';
    eventModal.querySelector('#event-venue').value = edit ? button.dataset.venue : '';
    eventModal.querySelector('#event-scheduled').value = edit ? button.dataset.scheduled : '';
    if (edit) {
        const settings = JSON.parse(button.dataset.eventSettings || '{}');
        if (settings.status && !Array.from(status.options).some(option => option.value === settings.status)) {
            const currentStatus = new Option(settings.status, settings.status);
            currentStatus.hidden = true;
            currentStatus.dataset.existingEventStatus = '';
            status.add(currentStatus);
        }
        Object.entries(settings).forEach(([name, value]) => {
            const field = form.elements.namedItem(name);
            if (field) field.value = name === 'registration_deadline' && value ? value.replace(' ', 'T').slice(0, 16) : (value ?? '');
        });
    }
    eventModal.querySelector('#event-kicker').textContent = edit ? 'Event settings' : 'New event';
    eventModal.querySelector('#event-title').textContent = edit ? 'Edit event' : 'Add event';
    eventModal.querySelector('#event-submit').textContent = edit ? 'Save changes' : 'Add event';
    eventModal.showModal();
}));

const sportsEventDeleteModal = document.getElementById('delete-sport-event-modal');
document.querySelectorAll('[data-sport-delete], [data-event-delete]').forEach(button => button.addEventListener('click', () => {
    if (!sportsEventDeleteModal) return;
    const deletingSport = Boolean(button.dataset.sportDelete);
    const name = button.dataset.name;
    sportsEventDeleteModal.querySelector('#delete-sport-event-action').value = deletingSport ? 'delete_sport' : 'delete_event';
    sportsEventDeleteModal.querySelector('#delete-sport-event-id').value = deletingSport ? button.dataset.sportDelete : button.dataset.eventDelete;
    sportsEventDeleteModal.querySelector('#delete-sport-event-title').textContent = `Delete ${deletingSport ? 'sport' : 'event'}?`;
    sportsEventDeleteModal.querySelector('#delete-sport-event-message').textContent = `Remove “${name}”? This action cannot be undone.`;
    sportsEventDeleteModal.showModal();
}));

const areaModal = document.getElementById('area-modal');
document.querySelectorAll('[data-area-modal]').forEach(button => button.addEventListener('click', () => {
    if (!areaModal) return;
    const edit = button.dataset.areaModal === 'edit';
    areaModal.querySelector('#area-id').value = edit ? button.dataset.id : '';
    areaModal.querySelector('#area-name').value = edit ? button.dataset.name : '';
    areaModal.querySelector('#area-coordinator').value = edit ? button.dataset.coordinator : '';
    areaModal.querySelector('#area-districts').value = edit ? button.dataset.districts : '';
    areaModal.querySelector('#area-kicker').textContent = edit ? 'Delegation settings' : 'New delegation';
    areaModal.querySelector('#area-title').textContent = edit ? 'Edit area' : 'Add area';
    areaModal.querySelector('#area-submit').textContent = edit ? 'Save changes' : 'Add area';
    areaModal.showModal();
}));

const entryModal = document.getElementById('entry-modal');
document.querySelectorAll('[data-entry-modal]').forEach(button => button.addEventListener('click', () => {
    if (!entryModal) return;
    entryModal.querySelector('#entry-event-id').value = button.dataset.event;
    entryModal.querySelector('#entry-event-label').textContent = button.dataset.label;
    entryModal.showModal();
}));

const navToggle = document.querySelector('.nav-toggle');
const siteNavigation = document.getElementById('site-navigation');
if (navToggle && siteNavigation) {
    navToggle.addEventListener('click', () => {
        const open = siteNavigation.classList.toggle('is-open');
        navToggle.classList.toggle('is-open', open);
        navToggle.setAttribute('aria-expanded', String(open));
        navToggle.setAttribute('aria-label', open ? 'Close navigation menu' : 'Open navigation menu');
    });
    siteNavigation.querySelectorAll('a').forEach(link => link.addEventListener('click', () => {
        siteNavigation.classList.remove('is-open');
        navToggle.classList.remove('is-open');
        navToggle.setAttribute('aria-expanded', 'false');
        navToggle.setAttribute('aria-label', 'Open navigation menu');
    }));
}

const liveResultsBadge = document.querySelector('[data-live-start]');
if (liveResultsBadge) {
    const liveStart = Date.parse(liveResultsBadge.dataset.liveStart);
    const liveEnd = Date.parse(liveResultsBadge.dataset.liveEnd);
    const updateLiveBadge = () => {
        const now = Date.now();
        liveResultsBadge.hidden = now < liveStart || now >= liveEnd;
        if (now < liveEnd) {
            const nextChange = now < liveStart ? liveStart : liveEnd;
            setTimeout(updateLiveBadge, Math.min(nextChange - now, 86400000));
        }
    };
    updateLiveBadge();
}

// The target is midnight in the Philippines, so each day changes at Manila midnight.
document.querySelectorAll('[data-games-start]').forEach(widget => {
    const start = new Date(widget.dataset.gamesStart).getTime();
    const dayMs = 24 * 60 * 60 * 1000;
    const daysValue = widget.querySelector('[data-unit="days"]');
    const daysLabel = widget.querySelector('[data-days-label]');
    const updateCountdown = () => {
        const remaining = start - Date.now();
        if (remaining <= 0) {
            widget.innerHTML = '<span class="countdown-label">Leyte Provincial Athletic Meet</span><strong>The Games are underway</strong>';
            return;
        }
        const days = Math.ceil(remaining / dayMs);
        daysValue.textContent = String(days).padStart(2, '0');
        daysLabel.textContent = days === 1 ? 'Day' : 'Days';
        setTimeout(updateCountdown, remaining - (days - 1) * dayMs);
    };
    updateCountdown();
});

// Count-up animation for leaderboard numbers (skipped when the visitor prefers reduced motion).
if (!window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
    document.querySelectorAll('[data-count]').forEach(el => {
        const target = parseInt(el.dataset.count, 10) || 0;
        if (target === 0) return;
        const row = el.closest('tr');
        const delay = row ? (parseInt(getComputedStyle(row).getPropertyValue('--i'), 10) || 0) * 70 + 250 : 250;
        const start = performance.now() + delay;
        el.textContent = '0';
        const tick = now => {
            const t = Math.min(Math.max((now - start) / 900, 0), 1);
            el.textContent = Math.round(target * (1 - Math.pow(1 - t, 3)));
            if (t < 1) requestAnimationFrame(tick);
        };
        requestAnimationFrame(tick);
    });
}

// Keep a signed-in administrator marked online while an admin page stays open and visible.
if (window.presenceUrl && window.csrfToken) {
    const sendPresence = () => {
        if (document.visibilityState !== 'visible') return;
        const body = new URLSearchParams({ csrf_token: window.csrfToken });
        fetch(window.presenceUrl, { method: 'POST', body, credentials: 'same-origin', keepalive: true }).catch(() => {});
    };
    setInterval(sendPresence, 120000);
    document.addEventListener('visibilitychange', sendPresence);
}

// Results progress board: filter sports by status and search by sport or event name.
document.querySelectorAll('[data-progress-controls]').forEach(controls => {
    const cards = Array.from(document.querySelectorAll('[data-progress-card]'));
    const buttons = Array.from(controls.querySelectorAll('[data-progress-filter]'));
    const search = controls.querySelector('[data-progress-search]');
    const empty = document.querySelector('[data-progress-empty]');
    let filter = 'all';
    const render = () => {
        const term = (search?.value || '').trim().toLowerCase();
        let shown = 0;
        cards.forEach(card => {
            const status = card.dataset.status;
            const statusMatch = filter === 'all' || (filter === 'complete' ? status === 'complete' : status !== 'complete');
            card.hidden = !(statusMatch && card.dataset.search.includes(term));
            if (!card.hidden) shown++;
            // While searching, open the sports whose events match so the event is in view.
            if (term && !card.hidden) card.open = true;
        });
        if (empty) empty.hidden = shown > 0;
    };
    const expand = controls.querySelector('[data-progress-expand]');
    expand?.addEventListener('click', () => {
        const open = expand.getAttribute('aria-pressed') !== 'true';
        cards.forEach(card => { card.open = open; });
        expand.setAttribute('aria-pressed', String(open));
        expand.textContent = open ? 'Collapse all' : 'Expand all';
    });
    buttons.forEach(button => button.addEventListener('click', () => {
        filter = button.dataset.progressFilter;
        buttons.forEach(other => {
            other.classList.toggle('selected', other === button);
            other.setAttribute('aria-pressed', String(other === button));
        });
        render();
    }));
    search?.addEventListener('input', render);
});

document.querySelectorAll('[data-admin-menu]').forEach(menu => {
    const button = menu.querySelector('.admin-nav-more');
    const setOpen = open => { menu.classList.toggle('is-open', open); button.setAttribute('aria-expanded', String(open)); };
    button.addEventListener('click', event => { event.stopPropagation(); setOpen(!menu.classList.contains('is-open')); });
    document.addEventListener('click', event => { if (!menu.contains(event.target)) setOpen(false); });
    document.addEventListener('keydown', event => { if (event.key === 'Escape' && menu.classList.contains('is-open')) { setOpen(false); button.focus(); } });
});

// Results page: search, division and status filters, and paging.
document.querySelectorAll('[data-results-browser]').forEach(browser => {
    const cards = [...browser.querySelectorAll('.result-card')];
    const search = browser.querySelector('[data-results-search]');
    const count = browser.querySelector('[data-results-count]');
    const empty = browser.querySelector('[data-results-empty]');
    const pages = browser.querySelector('[data-results-pages]');
    const pageSize = parseInt(browser.dataset.pageSize, 10) || 12;
    const text = new Map(cards.map(card => [card, card.textContent.replace(/\s+/g, ' ').toLowerCase()]));
    let division = '', state = '', page = 1;

    const render = (scroll = false) => {
        const terms = (search?.value || '').trim().toLowerCase().split(/\s+/).filter(Boolean);
        const matched = cards.filter(card => (!division || card.dataset.division === division)
            && (!state || card.dataset.state === state)
            && terms.every(term => text.get(card).includes(term)));
        const total = Math.max(1, Math.ceil(matched.length / pageSize));
        page = Math.min(page, total);
        const start = (page - 1) * pageSize;
        const visible = new Set(matched.slice(start, start + pageSize));
        cards.forEach(card => { card.hidden = !visible.has(card); });
        if (count) count.textContent = matched.length === cards.length
            ? `${cards.length} event${cards.length === 1 ? '' : 's'}`
            : `${matched.length} of ${cards.length} events`;
        if (empty && cards.length) empty.hidden = matched.length > 0;
        pages.replaceChildren();
        pages.hidden = total <= 1;
        if (total > 1) {
            const add = (label, target, opts = {}) => {
                const button = document.createElement('button');
                button.type = 'button'; button.textContent = label;
                button.disabled = !!opts.disabled; button.classList.toggle('active', !!opts.active);
                if (opts.active) button.setAttribute('aria-current', 'page');
                if (opts.aria) button.setAttribute('aria-label', opts.aria);
                button.addEventListener('click', () => { page = target; render(true); });
                pages.append(button);
            };
            const gap = () => { const s = document.createElement('span'); s.className = 'pagination-gap'; s.textContent = '…'; pages.append(s); };
            add('‹', page - 1, { disabled: page === 1, aria: 'Previous page' });
            const shown = [...new Set([1, page - 1, page, page + 1, total])].filter(n => n >= 1 && n <= total).sort((a, b) => a - b);
            shown.forEach((n, i) => { if (i && n - shown[i - 1] > 1) gap(); add(String(n), n, { active: n === page }); });
            add('›', page + 1, { disabled: page === total, aria: 'Next page' });
        }
        if (scroll) browser.scrollIntoView({ behavior: 'smooth', block: 'start' });
    };
    const bindChips = (attr, set) => browser.querySelectorAll(`[${attr}]`).forEach(chip => chip.addEventListener('click', () => {
        chip.parentElement.querySelectorAll(`[${attr}]`).forEach(other => {
            other.classList.toggle('is-active', other === chip);
            other.setAttribute('aria-pressed', String(other === chip));
        });
        set(chip.getAttribute(attr)); page = 1; render();
    }));
    bindChips('data-results-division', value => { division = value; });
    bindChips('data-results-state', value => { state = value; });
    search?.addEventListener('input', () => { page = 1; render(); });
    render();
});
document.querySelectorAll('.results-sports').forEach(strip => {
    const active = strip.querySelector('.is-active');
    if (active && strip.scrollWidth > strip.clientWidth) strip.scrollLeft = active.offsetLeft - (strip.clientWidth - active.offsetWidth) / 2;
});

// Homepage medal map: show the selected Area's rank and medals.
document.querySelectorAll('[data-medal-map]').forEach(map => {
    const areas = JSON.parse(map.querySelector('[data-medal-map-data]')?.textContent || '{}');
    const card = map.querySelector('[data-medal-map-card]');
    const field = name => card.querySelector(`[data-field="${name}"]`);
    const select = key => {
        const area = areas[key];
        if (!area) return;
        map.setAttribute('data-has-selection', '');
        map.querySelectorAll('[data-area-key]').forEach(el => {
            const on = el.dataset.areaKey === key;
            el.setAttribute('aria-pressed', String(on));
            el.classList.toggle('is-selected', on && el.matches('.medal-map-area'));
        });
        card.className = `medal-map-card ${area.brand}`;
        field('rank').textContent = area.rankLabel;
        field('name').textContent = area.name;
        ['gold', 'silver', 'bronze', 'total'].forEach(medal => { field(medal).textContent = area[medal]; });
        field('towns').textContent = area.towns.join(', ');
        const logo = field('logo');
        logo.hidden = !area.logo;
        if (area.logo) logo.src = area.logo;
    };
    map.querySelectorAll('[data-area-key]').forEach(el => {
        el.addEventListener('click', () => select(el.dataset.areaKey));
        if (el.matches('.medal-map-area')) el.addEventListener('keydown', event => {
            if (event.key !== 'Enter' && event.key !== ' ') return;
            event.preventDefault();
            select(el.dataset.areaKey);
        });
    });
});

// Medal table: copy the tally as a PNG image, or download it.
document.querySelectorAll('[data-tally-share]').forEach(share => {
    const section = share.closest('#medal-table');
    const table = section && section.querySelector('.score-table');
    if (!table || !window.HTMLCanvasElement) return;
    share.hidden = false;
    const status = share.querySelector('.tally-share-status');
    const say = (text, keep = false) => {
        status.textContent = text;
        clearTimeout(say.timer);
        if (text && !keep) say.timer = setTimeout(() => { status.textContent = ''; }, 3500);
    };
    const loadImage = src => new Promise(resolve => {
        if (!src) return resolve(null);
        const img = new Image();
        img.onload = () => resolve(img);
        img.onerror = () => resolve(null);
        img.src = src;
    });
    const roundRect = (ctx, x, y, w, h, r) => {
        ctx.beginPath();
        ctx.moveTo(x + r, y);
        ctx.arcTo(x + w, y, x + w, y + h, r);
        ctx.arcTo(x + w, y + h, x, y + h, r);
        ctx.arcTo(x, y + h, x, y, r);
        ctx.arcTo(x, y, x + w, y, r);
        ctx.closePath();
    };
    const fit = (ctx, text, max) => {
        if (ctx.measureText(text).width <= max) return text;
        while (text.length > 1 && ctx.measureText(text + '…').width > max) text = text.slice(0, -1);
        return text + '…';
    };

    const renderDrawn = async () => {
        const rows = [...table.querySelectorAll('tbody tr.row')].map(tr => ({
            rank: tr.querySelector('.rank').textContent.trim(),
            team: tr.querySelector('.team strong').textContent.trim(),
            band: getComputedStyle(tr).getPropertyValue('--band').trim() || '#0a6b25',
            logo: tr.querySelector('.team-logo') ? tr.querySelector('.team-logo').src : '',
            gold: tr.querySelector('.c-gold').dataset.count,
            silver: tr.querySelector('.c-silver').dataset.count,
            bronze: tr.querySelector('.c-bronze').dataset.count,
            total: tr.querySelector('.total strong').dataset.count,
        }));
        const medalSrc = medal => (table.querySelector('thead .medal-ic-' + medal) || {}).src;
        await Promise.all([
            document.fonts && document.fonts.load('800 60px "Barlow Condensed"'),
            document.fonts && document.fonts.load('700 20px Inter'),
            document.fonts && document.fonts.load('600 20px Inter'),
        ].filter(Boolean)).catch(() => {});
        const [logo, gold, silver, bronze, ...areaLogos] = await Promise.all([
            loadImage(share.dataset.logo), loadImage(medalSrc('gold')), loadImage(medalSrc('silver')), loadImage(medalSrc('bronze')),
            ...rows.map(row => loadImage(row.logo)),
        ]);

        const W = 1080, pad = 48, headH = 236, colH = 56, rowH = 84, gap = 12, footH = 92;
        const H = headH + 28 + colH + rows.length * (rowH + gap) + footH;
        const scale = 2;
        const canvas = document.createElement('canvas');
        canvas.width = W * scale;
        canvas.height = H * scale;
        const ctx = canvas.getContext('2d');
        ctx.scale(scale, scale);
        const condensed = (weight, size) => `${weight} ${size}px "Barlow Condensed", Impact, sans-serif`;
        const inter = (weight, size) => `${weight} ${size}px Inter, Arial, sans-serif`;

        // Page and header band.
        ctx.fillStyle = '#f4f8f2';
        ctx.fillRect(0, 0, W, H);
        const head = ctx.createLinearGradient(0, 0, W, headH);
        head.addColorStop(0, '#064d1a');
        head.addColorStop(1, '#0d8a30');
        ctx.fillStyle = head;
        ctx.fillRect(0, 0, W, headH);
        ctx.fillStyle = '#f2c230';
        ctx.fillRect(0, headH - 8, W, 8);

        let textX = pad;
        if (logo) {
            const lh = 132, lw = Math.min(260, logo.naturalWidth * lh / logo.naturalHeight);
            ctx.fillStyle = '#ffffff';
            roundRect(ctx, pad, (headH - 8 - lh - 28) / 2, lw + 28, lh + 28, 18);
            ctx.fill();
            ctx.drawImage(logo, pad + 14, (headH - 8 - lh) / 2, lw, lh);
            textX = pad + lw + 28 + 30;
        }
        ctx.textBaseline = 'alphabetic';
        ctx.fillStyle = '#ffd95a';
        ctx.font = inter(700, 17);
        ctx.fillText('2026 LEYTE PROVINCIAL ATHLETIC MEET', textX, 74);
        ctx.fillStyle = '#ffffff';
        ctx.font = condensed(800, 64);
        ctx.fillText(fit(ctx, share.dataset.title.toUpperCase(), W - pad - textX), textX, 138);
        ctx.fillStyle = '#d7f0d9';
        ctx.font = inter(600, 17);
        ctx.fillText(share.dataset.updated ? 'Updated ' + share.dataset.updated : 'Jaro, Leyte · December 5–9, 2026', textX, 178);

        // Column headings.
        const cols = { rank: pad + 34, team: pad + 92, gold: 640, silver: 746, bronze: 852, total: W - pad - 54 };
        let y = headH + 28;
        ctx.fillStyle = '#4b6150';
        ctx.font = inter(700, 15);
        ctx.textAlign = 'center';
        ctx.fillText('RANK', cols.rank, y + 34);
        ctx.textAlign = 'left';
        ctx.fillText('AREA', cols.team, y + 34);
        ctx.textAlign = 'center';
        [[gold, 'gold'], [silver, 'silver'], [bronze, 'bronze']].forEach(([img, key]) => {
            if (img) ctx.drawImage(img, cols[key] - 18, y + 4, 36, 36);
            else ctx.fillText(key.toUpperCase(), cols[key], y + 34);
        });
        ctx.fillText('TOTAL', cols.total, y + 34);
        y += colH;

        // One banded row per Area.
        const tierFill = { 1: ['#ffe98a', '#e0a800'], 2: ['#f3f6f8', '#9aa8af'], 3: ['#f6cfa6', '#b8692f'] };
        rows.forEach((row, i) => {
            const x = pad, w = W - pad * 2;
            ctx.save();
            ctx.shadowColor = 'rgba(15, 59, 30, .16)';
            ctx.shadowBlur = 14;
            ctx.shadowOffsetY = 4;
            ctx.fillStyle = row.band;
            roundRect(ctx, x, y, w, rowH, 16);
            ctx.fill();
            ctx.restore();

            // White panel behind the medal counts.
            ctx.fillStyle = 'rgba(255, 255, 255, .95)';
            roundRect(ctx, cols.gold - 62, y + 10, cols.total + 52 - (cols.gold - 62), rowH - 20, 12);
            ctx.fill();

            // Rank badge.
            const r = 24, cx = cols.rank, cy = y + rowH / 2;
            const tier = tierFill[row.rank];
            if (tier) {
                const g = ctx.createLinearGradient(cx - r, cy - r, cx + r, cy + r);
                g.addColorStop(0, tier[0]);
                g.addColorStop(1, tier[1]);
                ctx.fillStyle = g;
            } else {
                ctx.fillStyle = 'rgba(255, 255, 255, .22)';
            }
            ctx.beginPath();
            ctx.arc(cx, cy, r, 0, Math.PI * 2);
            ctx.fill();
            ctx.fillStyle = tier ? '#3a2a00' : '#ffffff';
            ctx.font = condensed(800, 30);
            ctx.textAlign = 'center';
            ctx.textBaseline = 'middle';
            ctx.fillText(row.rank, cx, cy + 1);

            // Area logo and name.
            let nameX = cols.team;
            const areaLogo = areaLogos[i];
            if (areaLogo) {
                ctx.fillStyle = '#ffffff';
                ctx.beginPath();
                ctx.arc(nameX + 28, cy, 29, 0, Math.PI * 2);
                ctx.fill();
                ctx.save();
                ctx.beginPath();
                ctx.arc(nameX + 28, cy, 26, 0, Math.PI * 2);
                ctx.clip();
                ctx.drawImage(areaLogo, nameX + 2, cy - 26, 52, 52);
                ctx.restore();
                nameX += 74;
            }
            ctx.fillStyle = '#ffffff';
            ctx.textAlign = 'left';
            ctx.font = condensed(800, 38);
            ctx.fillText(fit(ctx, row.team.toUpperCase(), cols.gold - 80 - nameX), nameX, cy + 2);

            // Counts.
            ctx.textAlign = 'center';
            ctx.font = condensed(800, 38);
            [['gold', '#9a6b00'], ['silver', '#5d6a70'], ['bronze', '#8a4a1c']].forEach(([key, color]) => {
                ctx.fillStyle = color;
                ctx.fillText(row[key], cols[key], cy + 2);
            });
            ctx.fillStyle = '#ffffff';
            ctx.beginPath();
            roundRect(ctx, cols.total - 40, y + 18, 80, rowH - 36, 10);
            ctx.fillStyle = row.band;
            ctx.fill();
            ctx.fillStyle = '#ffffff';
            ctx.fillText(row.total, cols.total, cy + 2);
            ctx.textBaseline = 'alphabetic';
            y += rowH + gap;
        });

        // Footer.
        ctx.fillStyle = '#4b6150';
        ctx.font = inter(600, 15);
        ctx.textAlign = 'left';
        ctx.fillText('Ranked by Gold, then Silver, then Bronze · Final / verified events only', pad, H - 46);
        ctx.fillStyle = '#0a6b25';
        ctx.font = inter(700, 15);
        ctx.textAlign = 'right';
        ctx.fillText(location.host, W - pad, H - 46);
        return new Promise(resolve => canvas.toBlob(resolve, 'image/png'));
    };

    // Exact copy of the on-page tally (podium + medal table), drawn from the page's own HTML and CSS.
    const toDataUrl = async url => {
        const blob = await fetch(url, { mode: 'cors' }).then(r => {
            if (!r.ok) throw new Error('fetch ' + url);
            return r.blob();
        });
        return new Promise((resolve, reject) => {
            const reader = new FileReader();
            reader.onload = () => resolve(reader.result);
            reader.onerror = reject;
            reader.readAsDataURL(blob);
        });
    };
    let fontCss = null;
    const loadFontCss = async () => {
        if (fontCss !== null) return fontCss;
        fontCss = '';
        const link = document.querySelector('link[href*="fonts.googleapis.com/css"]');
        if (!link) return fontCss;
        try {
            const css = await fetch(link.href).then(r => r.text());
            // Basic Latin covers every name and number on the tally (including ñ and ·).
            const faces = (css.match(/@font-face\s*{[^}]*}/g) || []).filter(face => /U\+0000-00FF/i.test(face));
            const inlined = await Promise.all(faces.map(async face => {
                const m = face.match(/url\(([^)]+)\)/);
                return m ? face.replace(m[1], await toDataUrl(m[1].replace(/['"]/g, ''))) : face;
            }));
            fontCss = inlined.join('\n');
        } catch (e) {
            fontCss = '';
        }
        return fontCss;
    };
    const pageCss = async used => {
        let css = '';
        for (const sheet of document.styleSheets) {
            let rules;
            try { rules = sheet.cssRules; } catch (e) { continue; }
            const base = sheet.href || location.href;
            let text = [...rules].map(rule => rule.cssText).join('\n');
            const urls = [...new Set((text.match(/url\((['"]?)([^'")]+)\1\)/g) || []))];
            for (const token of urls) {
                const raw = token.replace(/^url\((['"]?)/, '').replace(/['"]?\)$/, '');
                if (raw.startsWith('#') || raw.startsWith('data:')) continue;
                const abs = new URL(raw, base).href;
                const replacement = used.has(abs) ? 'url("' + await toDataUrl(abs).catch(() => '') + '")' : 'none';
                text = text.split(token).join(replacement);
            }
            css += text + '\n';
        }
        return css;
    };
    const renderPage = async () => {
        const scope = share.closest('.medal-tracker') || section.parentElement;
        const podium = scope.querySelector('.tracker-podium');
        const W = 1200;
        const container = scope.cloneNode(false);
        if (podium) container.appendChild(podium.cloneNode(true));
        container.appendChild(section.cloneNode(true));
        container.querySelectorAll('.tally-levels, .tally-actions').forEach(el => el.remove());
        container.querySelectorAll('[data-count]').forEach(el => { el.textContent = el.dataset.count; });

        // Background pictures the tally actually uses (for example the podium's lion), by absolute URL.
        const used = new Set();
        [podium, section].filter(Boolean).forEach(root => [root, ...root.querySelectorAll('*')].forEach(el => {
            [null, '::before', '::after'].forEach(pseudo => {
                (getComputedStyle(el, pseudo).backgroundImage.match(/url\("?([^")]+)"?\)/g) || [])
                    .forEach(u => used.add(u.replace(/^url\("?/, '').replace(/"?\)$/, '')));
            });
        }));
        const imgs = [...container.querySelectorAll('img')];
        await Promise.all(imgs.map(async img => {
            img.removeAttribute('loading');
            img.removeAttribute('srcset');
            img.src = await toDataUrl(img.src).catch(() => img.src);
        }));
        const bodyStyle = getComputedStyle(document.body);
        const css = (await loadFontCss()) + '\n' + (await pageCss(used))
            + '\n*,*::before,*::after{animation:none!important;transition:none!important}'
            + '\n.tally-capture{box-sizing:border-box;width:' + W + 'px;padding:36px 40px 28px;color:' + bodyStyle.color
            + ';font-family:' + bodyStyle.fontFamily + ';background:linear-gradient(165deg,#d3ecca 0%,#eaf7e5 38%,#f6fbf3 62%,#d9eed2 100%)}'
            + '\n.tally-capture>*{margin-top:0}.tally-capture-foot{display:flex;justify-content:space-between;margin-top:18px;font:600 14px/1.3 Inter,Arial,sans-serif;color:#4b6150}'
            + '.tally-capture-foot b{color:#0a6b25}';

        // Lay it out once at desktop width to measure its height.
        const frame = document.createElement('iframe');
        frame.setAttribute('aria-hidden', 'true');
        frame.style.cssText = 'position:fixed;left:-20000px;top:0;width:' + W + 'px;height:200px;border:0;visibility:hidden';
        document.body.appendChild(frame);
        try {
            const doc = frame.contentDocument;
            doc.open();
            doc.write('<!DOCTYPE html><html><head><meta charset="utf-8"></head><body style="margin:0"></body></html>');
            doc.close();
            const style = doc.createElement('style');
            style.textContent = css;
            doc.head.appendChild(style);
            const wrap = doc.createElement('div');
            wrap.className = 'tally-capture';
            wrap.appendChild(doc.importNode(container, true));
            const foot = doc.createElement('div');
            foot.className = 'tally-capture-foot';
            foot.innerHTML = '<span>2026 Leyte Provincial Athletic Meet · Official medal tally</span><b></b>';
            foot.querySelector('b').textContent = location.host;
            wrap.appendChild(foot);
            doc.body.appendChild(wrap);
            await doc.fonts.ready;
            await Promise.all([...doc.images].map(img => img.decode().catch(() => {})));
            const H = Math.ceil(wrap.getBoundingClientRect().height);
            const inner = wrap.cloneNode(true);
            const sheet = doc.createElement('style');
            sheet.textContent = css;
            inner.insertBefore(sheet, inner.firstChild);
            const xhtml = new XMLSerializer().serializeToString(inner);
            const svg = '<svg xmlns="http://www.w3.org/2000/svg" width="' + W + '" height="' + H + '">'
                + '<foreignObject x="0" y="0" width="100%" height="100%">' + xhtml + '</foreignObject></svg>';
            const img = await loadImage('data:image/svg+xml;charset=utf-8,' + encodeURIComponent(svg));
            if (!img) throw new Error('svg');
            const scale = 2;
            const canvas = document.createElement('canvas');
            canvas.width = W * scale;
            canvas.height = H * scale;
            const ctx = canvas.getContext('2d');
            ctx.scale(scale, scale);
            ctx.drawImage(img, 0, 0, W, H);
            // Throws on browsers that treat the picture as unsafe (then the drawn version is used).
            const blob = await new Promise((resolve, reject) => {
                try { canvas.toBlob(b => (b ? resolve(b) : reject(new Error('blob'))), 'image/png'); } catch (e) { reject(e); }
            });
            return blob;
        } finally {
            frame.remove();
        }
    };
    const render = () => renderPage().catch(() => renderDrawn());

    const fileName = () => {
        const d = new Date();
        const stamp = d.getFullYear() + String(d.getMonth() + 1).padStart(2, '0') + String(d.getDate()).padStart(2, '0');
        return `lpam-medal-table${share.dataset.level ? '-' + share.dataset.level : ''}-${stamp}.png`;
    };
    const download = blob => {
        const url = URL.createObjectURL(blob);
        const a = document.createElement('a');
        a.href = url;
        a.download = fileName();
        document.body.appendChild(a);
        a.click();
        a.remove();
        setTimeout(() => URL.revokeObjectURL(url), 1000);
    };
    const busy = (button, on) => { button.disabled = on; share.classList.toggle('is-busy', on); };

    share.querySelector('[data-tally-download]').addEventListener('click', async event => {
        const button = event.currentTarget;
        busy(button, true);
        say('Preparing image…', true);
        try {
            const blob = await render();
            if (!blob) throw new Error('no image');
            download(blob);
            say('Image downloaded');
        } catch (e) {
            say('Could not create the image');
        } finally {
            busy(button, false);
        }
    });

    share.querySelector('[data-tally-copy]').addEventListener('click', async event => {
        const button = event.currentTarget;
        busy(button, true);
        say('Preparing image…', true);
        try {
            if (!navigator.clipboard || !window.ClipboardItem) {
                const blob = await render();
                download(blob);
                say('Copying isn’t supported here, so the image was downloaded');
                return;
            }
            // Pass the promise straight to ClipboardItem so Safari keeps the click's permission.
            await navigator.clipboard.write([new ClipboardItem({ 'image/png': render() })]);
            say('Image copied. Paste it into a chat or post');
        } catch (e) {
            try {
                download(await render());
                say('Couldn’t copy, so the image was downloaded');
            } catch (e2) {
                say('Could not create the image');
            }
        } finally {
            busy(button, false);
        }
    });
});
