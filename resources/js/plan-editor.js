import './plan-editor.css';
import { area, bounds, distanceToSegment, edges, labelPoint, matchShapes, MIRROR } from './building/geometry.js';

const NS = 'http://www.w3.org/2000/svg';
const HINTS = {
    select: 'Нажмите на контур, чтобы изменить его. Точки можно перетаскивать. Колесо — масштаб, перетаскивание пустого места — сдвиг.',
    scale: 'Отметьте две точки, расстояние между которыми известно.',
    outline: 'Обведите наружный контур этажа. Чтобы закончить, нажмите на первую точку или Enter.',
    unit: 'Обведите помещение. Чтобы закончить, нажмите на первую точку или Enter.',
    common: 'Обведите лестницу, лифт или коридор. Чтобы закончить, нажмите на первую точку или Enter.',
    room: 'Обведите комнату по осям стен. Соседние комнаты должны касаться друг друга. Чтобы закончить, нажмите на первую точку или Enter.',
    window: 'Отметьте на наружной стене начало и конец окна.',
    balcony: 'Отметьте на наружной стене начало и конец балконной двери с окном.',
    door: 'Отметьте на стене между комнатами две точки: сначала сторону петель, потом сторону ручки.',
    passage: 'Отметьте на стене между комнатами начало и конец проёма.',
    entrance: 'Отметьте входную дверь на границе помещения: сначала сторону петель.',
};
const FLOOR_TOOLS = { select: 'Выбрать', scale: 'Масштаб', outline: 'Контур этажа', unit: 'Помещение', common: 'Общая зона' };
const ROOM_TOOLS = { select: 'Выбрать', room: 'Комната', window: 'Окно', balcony: 'Балкон', door: 'Дверь', passage: 'Проём', entrance: 'Вход' };
const OPENINGS = ['window', 'balcony', 'door', 'passage', 'entrance'];

document.querySelectorAll('[data-plan-editor]').forEach(mount);

function mount(root) {
    const config = JSON.parse(root.dataset.config);
    const shapes = config.geometry ?? { outline: [], units: [], common: [] };
    let scale = config.metersPerPixel ?? 0.02;
    let scaleKnown = Boolean(config.metersPerPixel) || !config.image;
    let tool = 'select';
    let draft = [];
    let cursor = null;
    let selected = null; // { kind: 'outline' | 'units' | 'common' | 'rooms' | 'openings', index }
    let focus = null; // index of the unit whose rooms are being marked
    let wall = null; // the wall the opening being drawn stands on
    let drag = null;
    let dirty = false;
    let saving = false;
    let image = null;
    let view = null;
    const undoStack = [];

    const make = (tag, props = {}, ...children) => {
        const node = Object.assign(document.createElement(tag), props);
        node.append(...children);

        return node;
    };
    const draw = (tag, attributes, text) => {
        const node = document.createElementNS(NS, tag);
        Object.entries(attributes).forEach(([key, value]) => node.setAttribute(key, value));
        if (text !== undefined) node.textContent = text;

        return node;
    };

    // ---- layout -----------------------------------------------------------
    root.className = 'pe';
    const svg = draw('svg', {});
    const toolButtons = (list, rooms) => Object.entries(list).map(([name, label]) => {
        const node = make('button', { type: 'button', textContent: label, onclick: () => setTool(name) });
        Object.assign(node.dataset, { tool: name, rooms });

        return node;
    });
    const backButton = make('button', { type: 'button', textContent: '← К этажу', onclick: () => setFocus(null) });
    const tools = [...toolButtons(FLOOR_TOOLS, false), ...toolButtons(ROOM_TOOLS, true)];
    const undoButton = make('button', { type: 'button', textContent: 'Отменить', onclick: undo });
    const straight = make('input', { type: 'checkbox', checked: true });
    const saveButton = make('button', { type: 'button', className: 'pe-save', textContent: 'Сохранить', onclick: save });
    const status = make('p', { className: 'pe-status', role: 'status' });
    const side = make('div', { className: 'pe-side' });
    root.append(
        make('div', { className: 'pe-bar' }, backButton, ...tools, undoButton, make('label', {}, straight, 'Прямые углы'), saveButton),
        status, make('div', { className: 'pe-canvas' }, svg), side,
    );

    // ---- state ------------------------------------------------------------
    const focused = () => (focus === null ? null : shapes.units[focus]);
    const inside = () => focused()?.layout ?? { rooms: [], openings: [] };
    const listOf = (kind) => (kind === 'rooms' || kind === 'openings' ? inside()[kind] : shapes[kind]);
    /** Corners of a shape, or both ends of a window or a door. */
    const polygonOf = ({ kind, index }) => (kind === 'outline' ? shapes.outline : listOf(kind)[index][kind === 'openings' ? 'line' : 'polygon']);
    const everyPolygon = () => [shapes.outline, ...shapes.units.map(({ polygon }) => polygon), ...shapes.common.map(({ polygon }) => polygon)];
    const everyLayoutPoint = () => shapes.units.flatMap(({ layout }) => (layout ? [...layout.rooms.flatMap(({ polygon }) => polygon), ...layout.openings.flatMap(({ line }) => line)] : []));
    /** Shapes that new points stick to. */
    const snapTargets = () => (focused() ? [focused().polygon, ...inside().rooms.map(({ polygon }) => polygon)] : everyPolygon());
    const layoutToEdit = () => (focused().layout ??= { rooms: [], openings: [] });
    const say = (message, error = false) => {
        status.textContent = message;
        status.dataset.error = error;
    };
    const remember = () => {
        undoStack.push(JSON.stringify({ shapes, scale, scaleKnown }));
        if (undoStack.length > 100) undoStack.shift();
        dirty = true;
    };
    function undo() {
        if (draft.length) draft.pop();
        else if (undoStack.length) {
            const previous = JSON.parse(undoStack.pop());
            Object.assign(shapes, previous.shapes);
            ({ scale, scaleKnown } = previous);
            selected = null;
            if (!shapes.units[focus]) focus = null;
            dirty = true;
        }
        render();
    }
    function setFocus(index) {
        selected = index === null ? { kind: 'units', index: focus } : null;
        focus = index;
        tool = 'select';
        draft = [];
        fit();
        say(index === null ? HINTS.select : `Помещение ${focused().code}: сначала обведите комнаты, потом отметьте окна и двери.`);
        render();
    }
    function setTool(name) {
        if (!scaleKnown && !['scale', 'select'].includes(name)) {
            name = 'scale';
            say('Сначала задайте масштаб: отметьте две точки с известным расстоянием.', true);
        } else if (OPENINGS.includes(name) && !inside().rooms.length) {
            name = 'room';
            say('Сначала обведите комнаты: окна и двери ставятся на их стены.', true);
        } else say(HINTS[name]);
        tool = name;
        draft = [];
        selected = null;
        render();
    }

    // ---- coordinates ------------------------------------------------------
    const fit = () => {
        const points = focused() ? focused().polygon : everyPolygon().flat();
        const box = points.length ? bounds(points) : { minX: 0, minY: 0, maxX: image ? 0 : 40, maxY: image ? 0 : 20 };
        if (image && !focused()) {
            box.minX = Math.min(box.minX, 0);
            box.minY = Math.min(box.minY, 0);
            box.maxX = Math.max(box.maxX, image.width * scale);
            box.maxY = Math.max(box.maxY, image.height * scale);
        }
        const margin = Math.max(box.maxX - box.minX, box.maxY - box.minY) * 0.04;
        view = { x: box.minX - margin, y: box.minY - margin, w: box.maxX - box.minX + margin * 2, h: box.maxY - box.minY + margin * 2 };
    };
    const toPlan = (event) => {
        const point = new DOMPoint(event.clientX, event.clientY).matrixTransform(svg.getScreenCTM().inverse());

        return [point.x, point.y];
    };
    const metresPerScreenPixel = () => 1 / (svg.getScreenCTM()?.a || 1);
    const round = (point) => point.map((value) => Math.round(value * 1000) / 1000);

    /** Snaps to existing corners first, then to existing walls, then to a right angle. */
    function snap(point, previous, ignore) {
        const reach = 10 * metresPerScreenPixel();
        const near = (a, b) => Math.hypot(a[0] - b[0], a[1] - b[1]);
        const corners = [...snapTargets().flat(), ...draft].filter((corner) => corner !== ignore);
        const corner = corners.filter((item) => near(item, point) < reach).sort((a, b) => near(a, point) - near(b, point))[0];
        if (corner) return [...corner];

        let result = [...point];
        if (straight.checked && previous) {
            const axis = Math.abs(point[0] - previous[0]) > Math.abs(point[1] - previous[1]) ? 1 : 0;
            result[axis] = previous[axis];
            // Keep the corner level with an existing one.
            const other = 1 - axis;
            const level = corners.map((item) => item[other]).filter((value) => Math.abs(value - result[other]) < reach)
                .sort((a, b) => Math.abs(a - result[other]) - Math.abs(b - result[other]))[0];
            if (level !== undefined) result[other] = level;

            return round(result);
        }
        for (const polygon of snapTargets()) {
            if (ignore && polygon.includes(ignore)) continue;
            for (const [a, b] of edges(polygon)) {
                const length = (b[0] - a[0]) ** 2 + (b[1] - a[1]) ** 2;
                const t = ((point[0] - a[0]) * (b[0] - a[0]) + (point[1] - a[1]) * (b[1] - a[1])) / length;
                const projected = [a[0] + (b[0] - a[0]) * t, a[1] + (b[1] - a[1]) * t];
                if (t > 0 && t < 1 && near(projected, point) < reach) return round(projected);
            }
        }

        return round(result);
    }

    /** The closest point on a wall of any room, or on the given wall. */
    function snapToWall(point, only = null) {
        let best = null;
        for (const edge of only ? [only] : inside().rooms.flatMap(({ polygon }) => edges(polygon))) {
            const distance = distanceToSegment(point, edge);
            if (best && distance >= best.distance) continue;
            const [a, b] = edge;
            const length = (b[0] - a[0]) ** 2 + (b[1] - a[1]) ** 2;
            const t = Math.max(0, Math.min(1, ((point[0] - a[0]) * (b[0] - a[0]) + (point[1] - a[1]) * (b[1] - a[1])) / length));
            best = { distance, edge, point: round([a[0] + (b[0] - a[0]) * t, a[1] + (b[1] - a[1]) * t]) };
        }

        return best;
    }
    const nextPoint = (event) => {
        const point = toPlan(event);
        if (tool === 'scale') return point;

        return OPENINGS.includes(tool) ? snapToWall(point, draft.length ? wall : null).point : snap(point, draft.at(-1));
    };

    // ---- drawing ----------------------------------------------------------
    function finish() {
        const polygon = draft.filter((point, index) => index === 0 || point.join() !== draft[index - 1].join());
        draft = [];
        if (polygon.length < 3) return render();
        remember();
        if (tool === 'outline') {
            shapes.outline = polygon;
            selected = { kind: 'outline' };
        } else if (tool === 'common') {
            shapes.common.push({ polygon });
            selected = { kind: 'common', index: shapes.common.length - 1 };
        } else if (tool === 'room') {
            layoutToEdit().rooms.push({ kind: 'other', area: null, polygon });
            selected = { kind: 'rooms', index: inside().rooms.length - 1 };
        } else {
            const last = shapes.units.at(-1);
            let number = shapes.units.length + 1;
            while (shapes.units.some(({ code }) => code === String(number))) number++;
            shapes.units.push({ code: String(number), entrance: last?.entrance ?? 1, type: last?.type ?? 'apartment', rooms: last?.rooms ?? 1, polygon, layout: null });
            selected = { kind: 'units', index: shapes.units.length - 1 };
        }
        render();
    }

    function finishOpening() {
        const line = draft;
        draft = [];
        if (line[0].join() === line[1].join()) return render();
        remember();
        layoutToEdit().openings.push({ type: tool, swing: 1, line });
        selected = { kind: 'openings', index: inside().openings.length - 1 };
        render();
    }

    function setScale(value) {
        const [a, b] = draft;
        const current = Math.hypot(b[0] - a[0], b[1] - a[1]);
        const real = Number(value.replace(',', '.'));
        if (!(real > 0) || !(current > 0)) return say('Введите расстояние в метрах, например 12,5.', true);
        draft = [];
        remember();
        // Shapes were traced over the drawing, so they grow together with it.
        const ratio = real / current;
        scale *= ratio;
        scaleKnown = true;
        [...everyPolygon().flat(), ...everyLayoutPoint()].forEach((point) => point.forEach((value, axis) => {
            point[axis] = Math.round(value * ratio * 1000) / 1000;
        }));
        fit();
        setTool('select');
        say('Масштаб задан. Теперь обведите контур этажа.');
    }

    svg.addEventListener('pointerdown', (event) => {
        if (event.button === 1 || (tool === 'select' && event.target === svg) || (tool === 'select' && event.target.tagName === 'image')) {
            drag = { pan: true, x: event.clientX, y: event.clientY, view: { ...view }, k: metresPerScreenPixel() };
            svg.setPointerCapture(event.pointerId);
            event.preventDefault();

            return;
        }
        if (event.button !== 0) return;
        if (tool === 'select') {
            const { vertex, kind, index } = event.target.dataset;
            if (vertex !== undefined) {
                remember();
                drag = { point: polygonOf(selected)[Number(vertex)] };
                svg.setPointerCapture(event.pointerId);
            } else if (kind) {
                selected = { kind, index: Number(index) };
                render();
            }

            return;
        }
        const point = nextPoint(event);
        if (OPENINGS.includes(tool)) {
            if (!draft.length) wall = snapToWall(point).edge;
            draft.push(point);
            if (draft.length === 2) return finishOpening();
        } else if (tool === 'scale') {
            if (draft.length === 2) draft = [];
            draft.push(point);
            if (draft.length === 2) say('Введите расстояние между точками в панели справа.');
        } else if (draft.length > 2 && point.join() === draft[0].join()) return finish();
        else draft.push(point);
        render();
    });
    svg.addEventListener('pointermove', (event) => {
        if (drag?.pan) {
            view.x = drag.view.x - (event.clientX - drag.x) * drag.k;
            view.y = drag.view.y - (event.clientY - drag.y) * drag.k;
        } else if (drag?.point) {
            const next = selected.kind === 'openings' ? snapToWall(toPlan(event)).point : snap(toPlan(event), null, drag.point);
            drag.point.splice(0, 2, ...next);
        } else if (draft.length) cursor = nextPoint(event);
        else return;
        renderCanvas();
    });
    const release = () => {
        if (drag) {
            const moved = drag.point;
            drag = null;
            if (moved) render();
        }
    };
    svg.addEventListener('pointerup', release);
    svg.addEventListener('pointercancel', release);
    svg.addEventListener('wheel', (event) => {
        event.preventDefault();
        const [x, y] = toPlan(event);
        const factor = event.deltaY > 0 ? 1.15 : 1 / 1.15;
        view = { x: x - (x - view.x) * factor, y: y - (y - view.y) * factor, w: view.w * factor, h: view.h * factor };
        renderCanvas();
    }, { passive: false });
    addEventListener('keydown', (event) => {
        if (['INPUT', 'SELECT', 'TEXTAREA'].includes(event.target.tagName)) return;
        if (event.key === 'Enter' && draft.length && tool !== 'scale' && !OPENINGS.includes(tool)) {
            event.preventDefault();
            finish();
        } else if (event.key === 'Escape') {
            draft = [];
            render();
        } else if (event.key === 'Delete' && selected) remove();
        else if ((event.ctrlKey || event.metaKey) && event.code === 'KeyZ') {
            event.preventDefault();
            undo();
        }
    });
    addEventListener('beforeunload', (event) => dirty && event.preventDefault());

    function remove() {
        remember();
        if (selected.kind === 'outline') shapes.outline = [];
        else listOf(selected.kind).splice(selected.index, 1);
        if (focused() && !inside().rooms.length && !inside().openings.length) focused().layout = null;
        selected = null;
        render();
    }

    // ---- saving -----------------------------------------------------------
    async function save() {
        if (saving) return;
        if (draft.length) return say('Закончите или отмените начатый контур (Enter или Esc).', true);
        saving = true;
        saveButton.disabled = true;
        const snapshot = JSON.stringify(shapes);
        try {
            const component = window.Livewire.find(root.closest('[wire\\:id]').getAttribute('wire:id'));
            const result = await component.saveGeometry(JSON.parse(snapshot), scaleKnown && image ? scale : null);
            say(result.message, !result.ok);
            if (result.ok && snapshot === JSON.stringify(shapes)) dirty = false;
        } catch (error) {
            console.error(error);
            say('Не удалось сохранить. Проверьте соединение и попробуйте ещё раз.', true);
        } finally {
            saving = false;
            saveButton.disabled = false;
        }
    }

    // ---- rendering --------------------------------------------------------
    function renderCanvas() {
        svg.setAttribute('viewBox', `${view.x} ${view.y} ${view.w} ${view.h}`);
        svg.style.cursor = tool === 'select' ? 'grab' : 'crosshair';
        const unit = metresPerScreenPixel();
        const nodes = [];
        if (image) nodes.push(draw('image', { href: config.image, x: 0, y: 0, width: image.width * scale, height: image.height * scale, opacity: 0.75 }));
        const join = (polygon) => polygon.map((point) => point.join()).join(' ');
        const shape = (kind, index, polygon, className) => {
            const active = selected?.kind === kind && (kind === 'outline' || selected.index === index);
            const node = draw('polygon', { points: join(polygon), class: `${kind === 'outline' ? '' : 'pe-shape'} ${className} ${active && kind !== 'outline' ? 'pe-selected' : ''}` });
            Object.assign(node.dataset, { kind, index });
            if (tool !== 'select') node.style.pointerEvents = 'none';
            nodes.push(node);
        };
        const caption = (polygon, text, size = 15) => {
            const [x, y] = labelPoint(polygon);
            nodes.push(draw('text', { x, y, class: 'pe-text', 'font-size': size * unit }, text));
        };
        if (focused()) {
            // Neighbours are only a background here.
            [...shapes.common, ...shapes.units].forEach(({ polygon }) => nodes.push(draw('polygon', { points: join(polygon), class: 'pe-far' })));
            inside().rooms.forEach(({ polygon, kind }, index) => {
                shape('rooms', index, polygon, 'pe-unit');
                caption(polygon, config.rooms[kind], 13);
            });
            nodes.push(draw('polygon', { points: join(focused().polygon), class: 'pe-frame' }));
            inside().openings.forEach(({ type, line: [a, b], swing }, index) => {
                if (type === 'door' || type === 'entrance') {
                    const tip = [a[0] - (b[1] - a[1]) * swing, a[1] + (b[0] - a[0]) * swing];
                    const radius = Math.hypot(b[0] - a[0], b[1] - a[1]);
                    nodes.push(draw('path', { d: `M${a.join(' ')}L${tip.join(' ')}A${radius} ${radius} 0 0 ${swing > 0 ? 0 : 1} ${b.join(' ')}`, class: 'pe-leaf' }));
                }
                const active = selected?.kind === 'openings' && selected.index === index;
                const node = draw('line', { x1: a[0], y1: a[1], x2: b[0], y2: b[1], class: `pe-opening pe-${type} ${active ? 'pe-active' : ''}` });
                Object.assign(node.dataset, { kind: 'openings', index });
                if (tool !== 'select') node.style.pointerEvents = 'none';
                nodes.push(node);
            });
        } else {
            shapes.common.forEach(({ polygon }, index) => shape('common', index, polygon, 'pe-common'));
            shapes.units.forEach(({ polygon, code }, index) => {
                shape('units', index, polygon, 'pe-unit');
                caption(polygon, code);
            });
            if (shapes.outline.length) shape('outline', 0, shapes.outline, 'pe-outline');
        }
        if (selected && tool === 'select') {
            polygonOf(selected).forEach(([cx, cy], vertex) => {
                const node = draw('circle', { cx, cy, r: 6 * unit, class: 'pe-vertex' });
                node.dataset.vertex = vertex;
                nodes.push(node);
            });
        }
        if (draft.length) {
            nodes.push(draw('polyline', { points: join(cursor && !(tool === 'scale' && draft.length === 2) ? [...draft, cursor] : draft), class: 'pe-draft' }));
            draft.forEach(([cx, cy]) => {
                const node = draw('circle', { cx, cy, r: 5 * unit, class: 'pe-vertex' });
                node.style.pointerEvents = 'none';
                nodes.push(node);
            });
        }
        svg.replaceChildren(...nodes);
    }

    function field(label, input) {
        return make('label', {}, label, input);
    }

    function renderSide() {
        if (tool === 'scale' && draft.length === 2) {
            const input = make('input', { inputMode: 'decimal' });
            const apply = () => setScale(input.value);
            input.addEventListener('keydown', (event) => event.key === 'Enter' && apply());
            side.replaceChildren(field('Расстояние между точками, м', input), make('button', { type: 'button', textContent: 'Задать масштаб', onclick: apply }));
            input.focus();

            return;
        }
        if (focused()) return renderRooms();
        const nodes = [];
        if (selected) {
            nodes.push(make('strong', { textContent: `Площадь: ${area(polygonOf(selected)).toFixed(2)} м²` }));
            if (selected.kind === 'units') {
                const unit = shapes.units[selected.index];
                const edit = (key, parse) => (event) => {
                    remember();
                    unit[key] = parse(event.target.value);
                    render();
                };
                const number = (value) => (value === '' ? null : Number(value));
                const type = make('select', { onchange: edit('type', String) }, ...Object.entries(config.types)
                    .map(([value, label]) => make('option', { value, textContent: label, selected: value === unit.type })));
                nodes.push(
                    field('Код на плане', make('input', { value: unit.code, maxLength: 30, onchange: edit('code', (value) => value.trim()) })),
                    field('Тип', type),
                    field('Подъезд', make('input', { type: 'number', min: 1, max: 50, value: unit.entrance ?? '', onchange: edit('entrance', number) })),
                    field('Комнат', make('input', { type: 'number', min: 0, max: 20, value: unit.rooms ?? '', onchange: edit('rooms', number) })),
                    make('button', {
                        type: 'button', className: 'pe-main', textContent: unit.layout ? `Комнаты: ${unit.layout.rooms.length}. Изменить` : 'Разметить комнаты',
                        onclick: () => setFocus(selected.index),
                    }),
                );
            }
            nodes.push(make('button', { type: 'button', textContent: 'Удалить контур', onclick: remove }));
        }
        const list = make('ul');
        shapes.units.forEach((unit, index) => {
            const row = make('button', { type: 'button', onclick: () => {
                tool = 'select';
                draft = [];
                selected = { kind: 'units', index };
                render();
            } }, make('span', { textContent: `${config.types[unit.type]} ${unit.code}` }), make('span', { textContent: `${area(unit.polygon).toFixed(1)} м²` }));
            row.setAttribute('aria-pressed', selected?.kind === 'units' && selected.index === index);
            list.append(make('li', {}, row));
        });
        nodes.push(make('strong', { textContent: `Помещений: ${shapes.units.length}` }), list);
        side.replaceChildren(...nodes);
    }

    const options = (labels, value) => Object.entries(labels).map(([key, label]) => make('option', { value: key, textContent: label, selected: key === value }));

    const moveLayout = ({ rooms, openings }, { move, mirrored }) => ({
        rooms: rooms.map((room) => ({ ...room, polygon: room.polygon.map(move) })),
        openings: openings.map((opening) => ({ ...opening, line: opening.line.map(move), swing: opening.swing * (mirrored ? -1 : 1) })),
    });

    function renderRooms() {
        const nodes = [];
        const { rooms, openings } = inside();
        const change = (action) => (event) => {
            remember();
            action(event.target.value);
            render();
        };
        if (selected?.kind === 'rooms') {
            const room = rooms[selected.index];
            nodes.push(
                field('Комната', make('select', { onchange: change((value) => { room.kind = value; }) }, ...options(config.rooms, room.kind))),
                field('Площадь по проекту, м²', make('input', {
                    type: 'number', min: 0.1, step: 0.01, value: room.area ?? '', placeholder: `по контуру ${area(room.polygon).toFixed(2)}`,
                    onchange: change((value) => { room.area = value === '' ? null : Number(value); }),
                })),
                make('button', { type: 'button', textContent: 'Удалить комнату', onclick: remove }),
            );
        } else if (selected?.kind === 'openings') {
            const opening = openings[selected.index];
            const [a, b] = opening.line;
            nodes.push(
                make('strong', { textContent: `Ширина: ${Math.hypot(b[0] - a[0], b[1] - a[1]).toFixed(2)} м` }),
                field('Тип', make('select', { onchange: change((value) => { opening.type = value; }) }, ...options(config.openings, opening.type))),
            );
            if (opening.type === 'door' || opening.type === 'entrance') {
                nodes.push(
                    make('button', { type: 'button', textContent: 'Открывать в другую комнату', onclick: change(() => { opening.swing *= -1; }) }),
                    // Turning the line around moves the hinges; the swing changes with it so that the door still opens into the same room.
                    make('button', { type: 'button', textContent: 'Перенести петли', onclick: change(() => { opening.line.reverse(); opening.swing *= -1; }) }),
                );
            }
            nodes.push(make('button', { type: 'button', textContent: 'Удалить', onclick: remove }));
        }

        if (!rooms.length) {
            const same = shapes.units.map((unit) => ({ unit, match: unit !== focused() && unit.layout ? matchShapes(unit.polygon, focused().polygon) : null })).filter(({ match }) => match);
            if (same.length) {
                nodes.push(make('strong', { textContent: 'Такой же контур уже размечен' }), ...same.map(({ unit, match }) => make('button', {
                    type: 'button', textContent: `Скопировать комнаты с ${unit.code}`, onclick: change(() => {
                        focused().layout = moveLayout(unit.layout, match);
                        say('Скопировано. Проверьте окна: в другом углу дома наружные стены могут быть другими.');
                    }),
                })));
            }
        }
        const sum = rooms.reduce((total, room) => total + (room.area ?? area(room.polygon)), 0);
        const list = make('ul');
        rooms.forEach((room, index) => {
            const row = make('button', { type: 'button', onclick: () => {
                tool = 'select';
                draft = [];
                selected = { kind: 'rooms', index };
                render();
            } }, make('span', { textContent: config.rooms[room.kind] }), make('span', { textContent: `${(room.area ?? area(room.polygon)).toFixed(2)} м²` }));
            row.setAttribute('aria-pressed', selected?.kind === 'rooms' && selected.index === index);
            list.append(make('li', {}, row));
        });
        nodes.push(make('strong', { textContent: `Помещение ${focused().code}: комнаты ${sum.toFixed(2)} из ${area(focused().polygon).toFixed(2)} м²` }), list);
        if (rooms.length && !selected) {
            // Offered only when the contour is symmetrical, so the rooms still fit into it.
            Object.entries({ sideways: 'Отразить слева направо', upright: 'Отразить сверху вниз' }).forEach(([name, label]) => {
                const match = matchShapes(focused().polygon, focused().polygon, [MIRROR[name]]);
                if (match) nodes.push(make('button', { type: 'button', textContent: label, onclick: change(() => { focused().layout = moveLayout(focused().layout, match); }) }));
            });
        }
        side.replaceChildren(...nodes);
    }

    function render() {
        cursor = null;
        backButton.hidden = !focused();
        tools.forEach((node) => {
            node.hidden = (node.dataset.rooms === 'true') !== Boolean(focused());
            node.setAttribute('aria-pressed', node.dataset.tool === tool);
        });
        undoButton.disabled = !draft.length && !undoStack.length;
        renderCanvas();
        renderSide();
    }

    fit();
    setTool('select');
    if (config.image) {
        const picture = new Image();
        picture.onload = () => {
            image = { width: picture.naturalWidth, height: picture.naturalHeight };
            fit();
            setTool(scaleKnown ? 'select' : 'scale');
        };
        picture.onerror = () => say('Не удалось загрузить чертёж.', true);
        picture.src = config.image;
    }
}
