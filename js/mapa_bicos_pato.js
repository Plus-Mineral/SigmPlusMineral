(function () {
    'use strict';

    const NS = 'http://www.w3.org/2000/svg';
    const DIRECTIONS = { N:'↑', NE:'↗', E:'→', SE:'↘', S:'↓', SW:'↙', W:'←', NW:'↖' };
    const BLOCKS = [
        { nome:'Bloco 01', altura:15, ini:1, fim:7 },
        { nome:'Bloco 02', altura:10, ini:8, fim:14 },
        { nome:'Bloco 03', altura:7, ini:15, fim:22 }
    ];

    function pad(n) { return String(n).padStart(2, '0'); }
    function lateralId(fileira, lado, bico) {
        return `F${pad(fileira)}${lado}-B${pad(bico)}`;
    }
    function centerId(fileira) { return `F${pad(fileira)}C`; }
    function el(name, attrs, parent, text) {
        const node = document.createElementNS(NS, name);
        Object.entries(attrs || {}).forEach(([key, value]) => node.setAttribute(key, value));
        if (text !== undefined && text !== null) node.textContent = text;
        if (parent) parent.appendChild(node);
        return node;
    }
    function blockFor(fileira) {
        return BLOCKS.find(block => fileira >= block.ini && fileira <= block.fim) || BLOCKS[0];
    }
    function normalizeMap(map) {
        const result = {};
        for (let fileira = 1; fileira <= 22; fileira++) {
            ['L', 'R'].forEach(lado => {
                for (let bico = 1; bico <= 11; bico++) {
                    const id = lateralId(fileira, lado, bico);
                    const raw = map && map[id];
                    let state = '', direction = null;
                    if (Array.isArray(raw)) {
                        state = raw[0] || '';
                        direction = raw[1] || null;
                    } else if (raw && typeof raw === 'object') {
                        state = raw.estado || '';
                        direction = raw.direcao || null;
                    } else if (typeof raw === 'string') {
                        if (raw.indexOf(':') >= 0) [state, direction] = raw.split(':', 2);
                        else state = raw;
                    }
                    if (state === 'aberto-pendente') state = 'aberto';
                    if (!['aberto', 'fechado', 'sem_bico'].includes(state)) state = '';
                    if (state === '' && (!raw || (typeof raw === 'object' && raw !== null))) {
                        state = bico <= 2 ? 'aberto' : 'fechado';
                        direction = null;
                    }
                    result[id] = { state, direction: state === 'aberto' ? direction : null };
                }
            });
            const center = map && map[centerId(fileira)];
            result[centerId(fileira)] = {
                state: center === 'fechado' || (center && center.estado === 'fechado') ? 'fechado'
                    : center === 'sem_bico' || (center && center.estado === 'sem_bico') ? 'sem_bico'
                    : 'aberto',
                direction: null
            };
        }
        return result;
    }
    function legacyObstructions(value) {
        const set = new Set();
        String(value || '').split('|').filter(Boolean).forEach(id => {
            const match = id.match(/^C([1-9]|1[01])([LR])-B([1-9]|1[01])$/);
            if (match) {
                set.add(lateralId(Number(match[1]), match[2], Number(match[3])));
            } else {
                set.add(id);
            }
        });
        return set;
    }

    function render(options) {
        const container = document.getElementById(options.containerId);
        if (!container) return;
        container.textContent = '';

        const svg = el('svg', {
            class: 'rdo-bicos-svg',
            viewBox: '0 0 1120 690',
            role: 'img',
            'aria-label': 'Vista superior da calha com 22 fileiras e 11 bicos de pato por lado'
        }, container);

        const map = normalizeMap(options.map || {});
        const obstructed = options.obstructed instanceof Set
            ? new Set(options.obstructed)
            : legacyObstructions(options.obstructed);
        const interactive = options.interactive !== false;
        const cw = 36, rh = 24, gap = 14, side = 104, channel = 84, top = 64, bottom = 66;
        const span = 11 * cw;
        const leftChannel = side + span;
        const rightChannel = leftChannel + channel;
        const centerX = leftChannel + channel / 2;
        const rowY = fileira => top + (fileira - 1) * rh + (fileira > 7 ? gap : 0) + (fileira > 14 ? gap : 0) + rh / 2;
        const yEnd = rowY(22) + rh / 2;
        const W = 1120;

        el('text', { x:side + span/2, y:18, 'text-anchor':'middle', class:'rdo-map-title' }, svg, 'LADO ESQUERDO · BICOS DE PATO');
        el('text', { x:rightChannel + span/2, y:18, 'text-anchor':'middle', class:'rdo-map-title' }, svg, 'LADO DIREITO · BICOS DE PATO');
        el('rect', { x:centerX-32, y:24, width:64, height:18, rx:4, fill:'#C8A96E' }, svg);
        el('text', { x:centerX, y:37, 'text-anchor':'middle', class:'rdo-map-center-chip' }, svg, 'CENTRO');

        for (let bico = 1; bico <= 11; bico++) {
            el('text', { x:side+(11-bico)*cw+cw/2, y:top-10, 'text-anchor':'middle', class:'rdo-map-num' }, svg, String(bico));
            el('text', { x:rightChannel+(bico-1)*cw+cw/2, y:top-10, 'text-anchor':'middle', class:'rdo-map-num' }, svg, String(bico));
        }

        el('rect', { x:leftChannel, y:top-14, width:channel, height:yEnd-top+24, rx:6,
            fill:'rgba(76,150,230,.10)', stroke:'rgba(108,182,255,.35)', 'stroke-width':1 }, svg);
        [centerX-26, centerX+26].forEach(x => el('line', { x1:x, y1:top-6, x2:x, y2:yEnd+8, class:'rdo-map-flow' }, svg));

        BLOCKS.forEach(block => {
            const y1 = rowY(block.ini) - rh/2 - 4;
            const y2 = rowY(block.fim) + rh/2 + 4;
            el('rect', { x:side-10, y:y1, width:W-(side-10)*2, height:y2-y1, rx:6,
                fill:'#182236', stroke:'rgba(200,169,110,.30)', 'stroke-width':1 }, svg);
            el('rect', { x:leftChannel, y:y1, width:channel, height:y2-y1,
                fill:'rgba(76,150,230,.17)', stroke:'rgba(108,182,255,.30)' }, svg);
            const middle = (y1+y2)/2;
            el('text', { x:26, y:middle, 'text-anchor':'middle', class:'rdo-map-block',
                transform:`rotate(-90 26 ${middle})` }, svg, `${block.nome.toUpperCase()} · ${block.altura} MM`);
            el('text', { x:W-26, y:middle, 'text-anchor':'middle', class:'rdo-map-block',
                transform:`rotate(90 ${W-26} ${middle})` }, svg, `${block.nome.toUpperCase()} · ${block.altura} MM`);
        });

        function updateHidden() {
            const hidden = document.getElementById(options.hiddenInputId);
            if (hidden) hidden.value = Array.from(obstructed).sort().join('|');
        }

        for (let fileira = 1; fileira <= 22; fileira++) {
            const y = rowY(fileira);
            el('line', { x1:side-6, y1:y, x2:leftChannel, y2:y, class:'rdo-map-pipe' }, svg);
            el('line', { x1:rightChannel, y1:y, x2:W-side+6, y2:y, class:'rdo-map-pipe' }, svg);
            el('text', { x:side-16, y:y+4, 'text-anchor':'end', class:'rdo-map-row' }, svg, String(fileira));
            el('text', { x:W-side+16, y:y+4, 'text-anchor':'start', class:'rdo-map-row' }, svg, String(fileira));

            const centerIdAtual = centerId(fileira);
            const centerIsObstructed = obstructed.has(centerIdAtual);
            const center = el('circle', {
                cx:centerX,
                cy:y,
                r:7,
                class:`rdo-map-center ${centerIsObstructed ? 'rdo-map-center-obstructed' : 'rdo-map-center-open'}`,
                'data-id':centerIdAtual,
                role:interactive?'button':null,
                tabindex:interactive?'0':null
            }, svg);
            if (interactive) {
                const toggleCenter = () => {
                    if (obstructed.has(centerIdAtual)) obstructed.delete(centerIdAtual);
                    else obstructed.add(centerIdAtual);
                    render(Object.assign({}, options, { obstructed }));
                };
                center.addEventListener('click', toggleCenter);
                center.addEventListener('keydown', event => {
                    if (event.key === 'Enter' || event.key === ' ') {
                        event.preventDefault();
                        toggleCenter();
                    }
                });
            }

            ['L', 'R'].forEach(lado => {
                for (let bico = 1; bico <= 11; bico++) {
                    const id = lateralId(fileira, lado, bico);
                    const cx = lado === 'L'
                        ? side+(11-bico)*cw+cw/2
                        : rightChannel+(bico-1)*cw+cw/2;
                    const state = map[id];
                    const isObstructed = obstructed.has(id);
                    const cls = isObstructed ? 'rdo-map-obstructed'
                        : state.state === 'fechado' ? 'rdo-map-closed'
                        : state.state === 'sem_bico' ? 'rdo-map-missing'
                        : 'rdo-map-open';
                    const group = el('g', { class:`rdo-map-nozzle ${cls}`, transform:`translate(${cx} ${y})`,
                        'data-id':id, role:interactive?'button':null, tabindex:interactive?'0':null }, svg);
                    el('circle', { r:7, class:'rdo-map-nozzle-circle' }, group);
                    if (isObstructed || state.state === 'fechado') {
                        el('path', { d:'M-4 0H4', class:'rdo-map-cap' }, group);
                    } else if (state.state === 'sem_bico') {
                        el('path', { d:'M-4 -4L4 4M4 -4L-4 4', class:'rdo-map-missing-mark' }, group);
                    } else if (state.direction && DIRECTIONS[state.direction]) {
                        const angle = {E:0,SE:45,S:90,SW:135,W:180,NW:225,N:270,NE:315}[state.direction] || 0;
                        const arrow = el('g', { transform:`rotate(${angle})` }, group);
                        el('polygon', { points:'6,-4 14,-7 14,7 6,4', class:'rdo-map-beak' }, arrow);
                    }
                    if (interactive) {
                        const toggle = () => {
                            if (obstructed.has(id)) obstructed.delete(id);
                            else obstructed.add(id);
                            render(Object.assign({}, options, { obstructed }));
                        };
                        group.addEventListener('click', toggle);
                        group.addEventListener('keydown', event => {
                            if (event.key === 'Enter' || event.key === ' ') {
                                event.preventDefault();
                                toggle();
                            }
                        });
                    }
                }
            });
        }
        updateHidden();
    }

    window.RdoMapaBicos = { render };
})();
