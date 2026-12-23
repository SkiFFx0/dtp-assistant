'use strict';

const $ = (id) => document.getElementById(id);
const TRI = { yes: 'да', no: 'нет', unknown: 'не указано' };
const TYPES = {
  rear_end: 'удар сзади', side: 'боковой удар', frontal: 'лобовое столкновение', parking: 'на парковке или во дворе',
  fixed_object: 'наезд на препятствие', pedestrian: 'наезд на пешехода', animal: 'наезд на животное', rollover: 'опрокидывание', other: 'другое',
};
const ROLES = { victim: 'пострадавшая сторона', at_fault: 'виновник', unknown: 'не указано' };
const ROUTES = {
  europrotocol: ['Подходит Европротокол', 'Полицию можно не вызывать: все условия выполнены.'],
  police: ['Нужна полиция', ''],
  emergency: ['Есть пострадавшие: вызывайте 103 и 102', 'Европротокол оформлять нельзя.'],
  need_data: ['Пока решить нельзя', 'Ответьте на вопросы ниже.'],
};
const EXAMPLES = {
  'Удар сзади': 'Сегодня около 9 утра стоял на светофоре на Абая - Байтурсынова, сзади в меня въехала Камри. Все целы. Водитель признал вину, у обоих есть ОГПО. Помяты бампер и крышка багажника, больше ничего не задето. На СТО сказали тысяч 280.',
  'Есть пострадавший': 'Вчера вечером на Саина меня подрезали, ударил машину в правый бок. Моя пассажирка ударилась головой, её тошнит. Второй водитель кричит, что виноват я.',
  'Мало данных': 'Во дворе поцарапали мне дверь, когда парковались. Водитель на месте, вину не отрицает.',
};
let currentId = null;

for (const [name, text] of Object.entries(EXAMPLES)) {
  const b = document.createElement('button');
  b.type = 'button';
  b.textContent = name;
  b.addEventListener('click', () => { $('text').value = text; updateCount(); $('text').focus(); });
  $('examples').append(b);
}

function updateCount() { $('count').textContent = `${$('text').value.length} / 2000`; }
$('text').addEventListener('input', updateCount);

async function send(url, text, button) {
  const label = button.textContent;
  button.disabled = true;
  button.textContent = 'Разбираю…';
  $('error').hidden = true;
  const started = performance.now();
  try {
    const res = await fetch(url, { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ text }) });
    const data = await res.json();
    if (!res.ok) throw new Error(data.error || 'Ошибка сервера.');
    render(data, Math.round(performance.now() - started));
    return true;
  } catch (e) {
    $('empty').hidden = true;
    $('error').textContent = e instanceof SyntaxError ? 'Сервер вернул неожиданный ответ.' : e.message;
    $('error').hidden = false;
    return false;
  } finally {
    button.disabled = false;
    button.textContent = label;
  }
}

// Только textContent: ответ модели никогда не вставляется как HTML
function list(el, items) {
  el.replaceChildren(...items.map((t) => { const li = document.createElement('li'); li.textContent = t; return li; }));
}

function render(d, totalMs) {
  currentId = d.id;
  const c = d.claim, r = d.decision;
  $('empty').hidden = true;
  $('result').hidden = false;
  const [title, note] = ROUTES[r.route];
  $('route').className = 'route ' + r.route;
  $('route').querySelector('strong').textContent = title;
  $('route').querySelector('span').textContent = r.route === 'police' ? 'Причина: ' + r.reasons.join('; ') + '.' : note;

  $('clarify').hidden = r.questions.length === 0;
  list($('questions'), r.questions);
  $('summary').textContent = c.summary;

  const rows = [
    ['Дата и время', c.date_time], ['Место', c.location], ['Тип ДТП', TYPES[c.accident_type]],
    ['Машин участвовало', c.vehicles_count], ['Роль заявителя', ROLES[c.user_role]], ['Пострадавшие', TRI[c.injured]],
    ['Ущерб третьим лицам', TRI[c.third_party_damage]], ['ОГПО у всех', TRI[c.both_insured]], ['Спор о вине', TRI[c.fault_dispute]],
    ['Второй водитель скрылся', TRI[c.other_driver_fled]], ['Полиция вызвана', TRI[c.police_called]],
    ['Сумма ущерба', c.estimated_damage_kzt === null ? null : c.estimated_damage_kzt.toLocaleString('ru-RU') + ' ₸'],
    ['Повреждения', c.damaged_parts.join(', ')],
  ];
  $('fields').replaceChildren(...rows.flatMap(([k, v]) => {
    const dt = document.createElement('dt'), dd = document.createElement('dd');
    dt.textContent = k;
    const none = v === null || v === '' || v === 'не указано';
    dd.textContent = none ? 'не указано' : String(v);
    if (none) dd.className = 'none';
    return [dt, dd];
  }));
  list($('steps'), r.steps);
  list($('documents'), r.documents);
  $('meta').textContent = `Заявление ${d.id}. Модель ${d.meta.model}: ${(d.meta.model_ms / 1000).toFixed(1)} с, весь запрос ${(totalMs / 1000).toFixed(1)} с. Скрыто персональных данных: ${d.masked_count}.`;
}

$('form').addEventListener('submit', (e) => { e.preventDefault(); send('/api/claims', $('text').value, $('submit')); });
$('clarify-form').addEventListener('submit', async (e) => {
  e.preventDefault();
  if (await send(`/api/claims/${currentId}/clarify`, $('answer').value, e.submitter)) $('answer').value = '';
});
