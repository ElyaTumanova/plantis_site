document.addEventListener('DOMContentLoaded', function () {
    const dataElement = document.getElementById('plnt-category-attributes-data');
    const container = document.getElementById('plnt-category-attributes');
    const addButton = document.getElementById('plnt-category-attribute-add');
    if (!dataElement || !container || !addButton) return;

    let config;
    try {
        config = JSON.parse(dataElement.textContent);
    } catch (error) {
        return; // Do not mark attributes as editable if their data could not be loaded.
    }
    if (!config || !config.attributes || !Array.isArray(config.saved) || !Array.isArray(config.defaultTaxonomies)) return;
    const {attributes, saved, defaultTaxonomies} = config;
    let nextIndex = 0;
    if (window.jQuery && window.jQuery.fn.selectWoo) {
        window.jQuery('#plnt-category-tags').selectWoo({width: '100%', placeholder: 'Выберите метки', closeOnSelect: false});
        window.jQuery('#plnt-category-brands').selectWoo({width: '100%', placeholder: 'Выберите бренды', closeOnSelect: false});
    }

    const present = document.createElement('input');
    present.type = 'hidden';
    present.name = 'plnt_category_attrs_present';
    present.value = '1';

    function addOption(select, value, label, selected = false) {
        const option = new Option(label, value, false, selected);
        select.add(option);
    }

    function addRow(taxonomy = '', selectedIds = []) {
        const index = nextIndex++;
        const row = document.createElement('div');
        row.className = 'plnt-category-attribute-row';

        const attrSelect = document.createElement('select');
        attrSelect.name = 'plnt_category_attr_taxonomy[' + index + ']';
        attrSelect.className = 'plnt-category-attribute-taxonomy';
        attrSelect.setAttribute('aria-label', 'Атрибут');
        addOption(attrSelect, '', 'Выберите атрибут');

        Object.entries(attributes).forEach(([key, item]) => {
            addOption(attrSelect, key, item.label);
        });

        const valueSelect = document.createElement('select');
        valueSelect.name = 'plnt_category_attr_term_ids[' + index + '][]';
        valueSelect.multiple = true;
        valueSelect.className = 'plnt-category-attribute-values';
        valueSelect.setAttribute('aria-label', 'Значения атрибута');

        const valuesWrap = document.createElement('div');
        valuesWrap.className = 'plnt-category-attribute-values-wrap';
        valuesWrap.appendChild(valueSelect);

        const remove = document.createElement('button');
        remove.type = 'button';
        remove.className = 'button-link-delete plnt-category-attribute-remove';
        remove.textContent = 'Удалить';
        remove.addEventListener('click', () => row.remove());

        function renderValues(selected) {
            const current = attributes[attrSelect.value];
            const selectedSet = new Set(selected.map(String));
            valueSelect.replaceChildren();

            (current ? current.values : []).forEach(item => {
                addOption(valueSelect, item.id, item.name, selectedSet.has(String(item.id)));
            });

            if (window.jQuery) {
                window.jQuery(valueSelect).trigger('change');
            }
        }

        attrSelect.addEventListener('change', () => renderValues([]));
        row.append(attrSelect, valuesWrap, remove);
        container.appendChild(row);
        attrSelect.value = taxonomy;
        renderValues(selectedIds);

        if (window.jQuery && window.jQuery.fn.selectWoo) {
            window.jQuery(valueSelect).selectWoo({
                width: '100%',
                placeholder: 'Выберите значения',
                closeOnSelect: false
            });
        }
    }

    // Старый формат хранения: одна строка на каждую пару атрибут/значение.
    // Для интерфейса объединяем строки одного атрибута в мультиселект.
    const grouped = new Map();

    if (Array.isArray(saved)) {
        saved.forEach(item => {
            if (!item || !item.taxonomy || !item.term_id) return;
            if (!grouped.has(item.taxonomy)) grouped.set(item.taxonomy, []);
            grouped.get(item.taxonomy).push(String(item.term_id));
        });
    }

    // Предустановленные атрибуты показываем первыми, не дублируя сохранённые.
    defaultTaxonomies.forEach(taxonomy => {
        if (!attributes[taxonomy]) return;
        addRow(taxonomy, grouped.get(taxonomy) || []);
        grouped.delete(taxonomy);
    });
    grouped.forEach((ids, taxonomy) => {
        if (attributes[taxonomy]) addRow(taxonomy, ids);
    });
    addButton.addEventListener('click', () => addRow());
    container.appendChild(present);
});
