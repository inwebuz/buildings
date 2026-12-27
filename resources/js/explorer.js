import { drawPlan } from './building/plan2d.js';

const root = document.querySelector('[data-explorer]');
if (root) start(root).catch((error) => {
    console.error(error);
    root.querySelector('[data-hint]').textContent = JSON.parse(root.dataset.config).text.load_error;
});

async function start(root) {
    const config = JSON.parse(root.dataset.config);
    const { text, type: typeNames, status: statusNames } = config;
    const find = (name) => root.querySelector(`[data-${name}]`);
    const load = async (url) => {
        const response = await fetch(url, { headers: { Accept: 'application/json' } });
        if (!response.ok) throw new Error(`${url}: ${response.status}`);

        return response.json();
    };
    const [data, units] = await Promise.all([load(config.sceneUrl), load(config.unitsUrl)]);

    const state = { ...config.selection };
    // Links from the room list look like ?rooms=2&free=1.
    const query = new URLSearchParams(location.search);
    const filter = { type: '', rooms: ['1', '2', '3', '4'].includes(query.get('rooms')) ? query.get('rooms') : '', free: query.has('free') };
    find('filter="rooms"').value = filter.rooms;
    find('filter="free"').checked = filter.free;
    let scene = null;

    const make = (tag, className, content) => {
        const node = document.createElement(tag);
        if (className) node.className = className;
        if (content !== undefined) node.textContent = content;

        return node;
    };
    const size = (unit) => unit.area.toLocaleString(document.documentElement.lang);
    const currentBlock = () => data.blocks.find(({ id }) => id === state.block);
    const currentUnit = () => units.find(({ id }) => id === state.unit);
    const title = (unit) => `${typeNames[unit.type]} ${text.number} ${unit.number}`;
    const filtering = () => Boolean(filter.type || filter.rooms || filter.free);
    const matches = (unit) => (!filter.type || unit.type === filter.type)
        && (!filter.rooms || (filter.rooms === '4' ? unit.rooms >= 4 : unit.rooms === Number(filter.rooms)))
        && (!filter.free || unit.status === 'free');

    // ---- navigation -------------------------------------------------------
    const urlFor = ({ block, floor, unit }) => {
        if (block == null) return config.baseUrl;

        return [config.baseUrl, 'blocks', block, floor, floor == null ? null : unit].filter((part) => part != null).join('/');
    };
    const go = (next, { push = true } = {}) => {
        Object.assign(state, { block: null, floor: null, unit: null }, next);
        if (push) history.pushState({ ...state }, '', urlFor(state));
        scene?.select(state);
        render();
    };
    history.replaceState({ ...state }, '');
    addEventListener('popstate', (event) => event.state && go(event.state, { push: false }));

    const pick = (unit) => go({ block: unit.block, floor: unit.floor, unit: unit.id });

    // ---- panel ------------------------------------------------------------
    const button = (label, active, onClick, className = 'chip') => {
        const node = make('button', className, label);
        node.type = 'button';
        node.setAttribute('aria-pressed', active);
        node.addEventListener('click', onClick);

        return node;
    };

    function renderBlocks() {
        find('blocks').replaceChildren(
            button(text.all_blocks, state.block == null, () => go({})),
            ...data.blocks.map((block) => button(`${text.block} ${block.name}`, block.id === state.block, () => go({ block: block.id }))),
        );
    }

    function renderFloors() {
        const block = currentBlock();
        const list = find('floors');
        list.hidden = !block;
        if (!block) return;
        list.replaceChildren(...[...block.floors].reverse().map((floor) => {
            const count = units.filter((unit) => unit.block === block.id && unit.floor === floor.number && unit.status === 'free' && matches(unit)).length;
            const node = button(String(floor.number), floor.number === state.floor, () => go({ block: block.id, floor: floor.number }), 'floor');
            node.setAttribute('aria-label', `${text.floor} ${floor.number}. ${text.free_count}: ${count}`);
            node.append(make('small', '', count));
            node.dataset.empty = count === 0;

            return node;
        }));
    }

    function renderPlan() {
        const holder = find('plan');
        const block = currentBlock();
        const floor = block?.floors.find(({ number }) => number === state.floor);
        holder.hidden = !floor;
        if (!floor) return;
        const onFloor = new Map(units.filter((unit) => unit.block === block.id && unit.floor === floor.number).map((unit) => [unit.code, {
            ...unit, matches: matches(unit), label: `${title(unit)}, ${size(unit)} ${text.sqm}, ${statusNames[unit.status]}`,
        }]));
        holder.replaceChildren(drawPlan(data.plans[floor.plan], onFloor, {
            selected: state.unit, onPick: pick, label: `${text.plan}: ${text.block} ${block.name}, ${text.floor} ${floor.number}`,
        }));
    }

    function renderCard() {
        const card = find('card');
        const unit = currentUnit();
        card.hidden = !unit;
        if (!unit) return;
        const block = data.blocks.find(({ id }) => id === unit.block);
        const badge = make('span', 'badge', statusNames[unit.status]);
        badge.dataset.status = unit.status;
        const facts = make('dl', 'facts');
        [
            [text.area, `${size(unit)} ${text.sqm}`],
            unit.rooms ? [text.rooms, unit.rooms] : null,
            [text.block, block.name],
            unit.entrance ? [text.entrance, unit.entrance] : null,
            [text.floor, unit.floor],
        ].filter(Boolean).forEach(([name, value]) => {
            const row = make('div');
            row.append(make('dt', '', name), make('dd', '', value));
            facts.append(row);
        });
        card.replaceChildren(badge, make('h2', '', title(unit)), facts);
        if (unit.status === 'free') card.append(make('p', 'price', unit.price ?? text.price_on_request));
        if (unit.status === 'free') {
            const request = make('button', 'button', text.request);
            request.type = 'button';
            request.addEventListener('click', () => dispatchEvent(new CustomEvent('lead:open', {
                detail: { id: unit.id, title: `${title(unit)}, ${size(unit)} ${text.sqm}, ${text.block.toLowerCase()} ${block.name}, ${text.floor.toLowerCase()} ${unit.floor}` },
            })));
            card.append(request);
        }
        const more = make('a', 'link card-more', text.more);
        more.href = `${config.unitUrl}/${unit.id}`;
        card.append(more);
    }

    function renderList() {
        const holder = find('list');
        const rank = (unit) => (unit.status === 'free' ? 0 : 2) + (unit.type === 'apartment' ? 0 : 1);
        const rows = units.filter((unit) => matches(unit) && (state.block == null || unit.block === state.block) && (state.floor == null || unit.floor === state.floor)).sort((a, b) => rank(a) - rank(b));
        holder.replaceChildren(...rows.map((unit) => {
            const row = button('', unit.id === state.unit, () => pick(unit), 'row');
            const block = data.blocks.find(({ id }) => id === unit.block);
            const status = make('span', 'badge', statusNames[unit.status]);
            status.dataset.status = unit.status;
            row.append(
                make('strong', '', title(unit)),
                make('span', '', `${size(unit)} ${text.sqm}`),
                make('span', 'where', `${text.block} ${block.name}, ${text.floor.toLowerCase()} ${unit.floor}`),
                status,
            );

            return row;
        }));
        if (!rows.length) holder.append(make('p', 'empty', text.nothing));
        find('count').textContent = `${text.free_count}: ${rows.filter(({ status }) => status === 'free').length}`;
    }

    function render() {
        renderBlocks();
        renderFloors();
        renderPlan();
        renderCard();
        renderList();
        find('back').hidden = state.block == null;
        find('hint').textContent = !scene ? text.no_webgl : state.floor == null ? text.hint_building : text.hint_floor;
        renderLabels();
    }

    // ---- 3D ---------------------------------------------------------------
    const stage = find('stage');
    const labels = find('labels');
    const tip = find('tip');

    const syncScene = () => scene?.setUnits(new Map(units.map((unit) => [
        `${unit.block}:${unit.floor}:${unit.code}`, { id: unit.id, status: unit.status, matches: matches(unit) },
    ])), filtering());

    function renderLabels() {
        if (!scene) return;
        const onFloor = new Map(units.filter((unit) => unit.block === state.block && unit.floor === state.floor).map((unit) => [unit.code, unit]));
        const points = scene.labels();
        if (labels.childElementCount !== points.length || labels.dataset.floor !== `${state.block}:${state.floor}`) {
            labels.replaceChildren(...points.map(({ code }) => make('span', '', onFloor.get(code)?.number ?? '')));
            labels.dataset.floor = `${state.block}:${state.floor}`;
        }
        points.forEach(({ x, y }, index) => {
            labels.children[index].style.transform = `translate(${x}px, ${y}px) translate(-50%, -50%)`;
        });
    }

    const findUnit = ({ block, floor, code }) => units.find((unit) => unit.block === block && unit.floor === floor && unit.code === code);

    const onHover = (target, position) => {
        tip.hidden = !target;
        if (!target) return;
        const open = target.block === state.block && target.floor === state.floor;
        const unit = open && findUnit(target);
        if (open && !unit) {
            tip.hidden = true;

            return;
        }
        const block = data.blocks.find(({ id }) => id === target.block);
        const free = units.filter((item) => item.block === target.block && item.floor === target.floor && item.status === 'free').length;
        tip.textContent = unit ? `${title(unit)} · ${size(unit)} ${text.sqm} · ${statusNames[unit.status]}`
            : `${text.block} ${block.name} · ${text.floor.toLowerCase()} ${target.floor} · ${text.free_count.toLowerCase()} ${free}`;
        const left = Math.min(position[0] + 14, stage.clientWidth - tip.offsetWidth - 8);
        tip.style.transform = `translate(${left}px, ${Math.max(8, position[1] - 40)}px)`;
    };
    const onPick = (target) => {
        const open = target.block === state.block && target.floor === state.floor;
        if (!open) return go({ block: target.block, floor: target.floor });
        const unit = findUnit(target);
        if (unit) pick(unit);
    };

    find('back').addEventListener('click', () => {
        if (state.unit != null) go({ block: state.block, floor: state.floor });
        else if (state.floor != null) go({ block: state.block });
        else go({});
    });
    root.querySelectorAll('[data-filter]').forEach((input) => input.addEventListener('change', () => {
        filter[input.dataset.filter] = input.type === 'checkbox' ? input.checked : input.value;
        syncScene();
        render();
    }));

    render();
    if (state.block != null) root.scrollIntoView();
    try {
        // three.js is a separate chunk: the plan and the list work before it arrives.
        const [{ BuildingScene }, { loadBuildings }] = await Promise.all([import('./building/scene.js'), import('./building/lit.js')]);
        scene = new BuildingScene(stage, data, { statusColors: config.colors, onHover, onPick, lit: await loadBuildings(data.render) });
        scene.onRender = renderLabels;
        syncScene();
        scene.select(state, true);
        find('zoom').hidden = false;
        find('zoom').addEventListener('click', (event) => event.target.dataset.zoomBy && scene.zoom(Number(event.target.dataset.zoomBy)));
    } catch (error) {
        console.warn('3D is not available', error);
        root.classList.add('no-3d');
    }
    root.classList.add('ready');
    render();
}
