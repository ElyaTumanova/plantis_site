(function ($) {
    'use strict';

    $(function () {
        const config = window.plntExpressProduct;
        const $modal = $('#plnt-express-modal');
        const $form = $('#plnt-express-form');
        const $dialog = $modal.find('.plnt-express-modal__dialog');
        const $attributes = $('#plnt-express-attributes');
        const $categories = $('#plnt-express-categories');
        const $tags = $('#plnt-express-tags');
        const $brands = $('#plnt-express-brands');
        const $error = $('#plnt-express-error');
        const $save = $('#plnt-express-save');
        const $next = $('#plnt-express-next');
        const $back = $('#plnt-express-back');
        const $importStatus = $('#plnt-express-import-result');
        const selectPlugin = $.fn.selectWoo ? 'selectWoo' : ($.fn.select2 ? 'select2' : null);
        const attributeOptionsCache = Object.create(null);
        let busy = false;
        let importing = false;
        let skuLookupPromise = null;
        let latestSkuRequest = 0;
        let skuAutomaticallyFilled = false;
        let priceManuallyEdited = false;
        let currentStep = 1;
        let automaticTags = new Set();
        let suppressedTags = new Set();
        let $openButton;

        if (!$modal.length || !config || !selectPlugin) {
            return;
        }

        // В накладной форму открывает пункт в поиске товаров; отдельная кнопка нужна только в списке товаров.
        if ($('#posts-filter').length && $('body').hasClass('post-type-product')) {
            $openButton = $('<button type="button" class="page-title-action">Добавить товар — экспресс</button>');
            const $addNew = $('.wrap .page-title-action').first();

            if ($addNew.length) {
                $addNew.after($openButton);
            } else {
                $('.wrap .wp-heading-inline').first().after($openButton);
            }
        }

        function values($select) {
            return ($select.val() || []).map(Number).filter(Boolean);
        }

        function showError(message) {
            $error.empty().append($('<p/>').text(message)).prop('hidden', false);
        }

        function clearError() {
            $error.empty().prop('hidden', true);
        }

        function recommendedPrice(purchasePrice) {
            const tiers = Array.isArray(config.pricingTiers) ? config.pricingTiers : [];

            if (!Number.isFinite(purchasePrice) || purchasePrice < 0) {
                return null;
            }

            for (const tier of tiers) {
                if (!tier || typeof tier !== 'object') {
                    continue;
                }

                const limitRaw = String(tier.max_cost ?? '').trim();
                const multiplierRaw = String(tier.multiplier ?? '').trim().replace(',', '.');
                const extraRaw = String(tier.extra ?? '').trim().replace(',', '.');

                const limit = Number(limitRaw.replace(',', '.'));
                const multiplier = Number(multiplierRaw);
                const extra = extraRaw === '' ? 0 : Number(extraRaw);

                if (
                    limitRaw !== '' &&
                    (!Number.isFinite(limit) || purchasePrice >= limit)
                ) {
                    continue;
                }

                if (
                    multiplierRaw === '' ||
                    !Number.isFinite(multiplier) ||
                    multiplier < 0
                ) {
                    continue;
                }

                if (!Number.isFinite(extra) || extra < 0) {
                    continue;
                }

                // Закупочная × коэффициент + надбавка.
                // Округление вверх до 10 рублей.
                return Math.ceil((purchasePrice * multiplier + extra) / 10) * 10;
            }

            return null;
        }


        // Accept localized decimal and grouped numbers; keep monetary inputs at cent precision.
        function normalizeMoney(value) {
            let s = String(value ?? '').replace(/[\s\u00a0\u202f]+/g, '');
            if (!/^\d+(?:[.,]\d+)*$/.test(s)) return null;
            const dot = s.lastIndexOf('.'), comma = s.lastIndexOf(',');
            if (dot >= 0 && comma >= 0) {
                const pos = Math.max(dot, comma), group = s[pos] === '.' ? ',' : '.';
                const whole = s.slice(0, pos);
                if (!(group === ',' ? /^\d{1,3}(?:,\d{3})+$/ : /^\d{1,3}(?:\.\d{3})+$/).test(whole)) return null;
                s = whole.split(group).join('') + '.' + s.slice(pos + 1);
            } else if (dot >= 0 || comma >= 0) {
                const sep = dot >= 0 ? '.' : ',', parts = s.split(sep);
                if (parts.length > 2 || (parts[1].length === 3 && parts[0].length <= 3 && parts[0][0] !== '0')) {
                    if (!(sep === ',' ? /^\d{1,3}(?:,\d{3})+$/ : /^\d{1,3}(?:\.\d{3})+$/).test(s)) return null;
                    s = parts.join('');
                } else s = parts.join('.');
            }
            let [whole, fraction = ''] = s.split('.');
            whole = whole.replace(/^0+/, '') || '0';
            fraction = fraction.replace(/0+$/, '');
            if (fraction.length > 2 || whole.length > 16 || Number(s) >= 1e16) return null;
            return whole + (fraction ? '.' + fraction : '');
        }
        function normalizeMoneyField() {
            const value = normalizeMoney(this.value);
            if (value !== null) this.value = value;
        }
        function pasteMoney(event) {
            const clipboard = event.originalEvent.clipboardData;
            if (!clipboard) return;
            const text = clipboard.getData('text');
            const combined = this.value.slice(0, this.selectionStart) + text + this.value.slice(this.selectionEnd);
            const value = normalizeMoney(combined);
            if (value !== null) {
                event.preventDefault();
                this.value = value;
                $(this).trigger('input');
            }
        }
        $('#plnt-express-cost,#plnt-express-price')
            .on('paste', pasteMoney).on('change', normalizeMoneyField);

        // Пользователь вручную изменил цену продажи.
        $('#plnt-express-price').on('input', function () {
            priceManuallyEdited = true;
        });

        // Автоматический расчёт после изменения закупочной цены.
        $('#plnt-express-cost').on('change', function () {
            if (config.isInvoice || priceManuallyEdited) {
                return;
            }

            const rawCost = String(this.value || '').trim();

            if (rawCost === '') {
                $('#plnt-express-price').val('');
                return;
            }

            const normalized = normalizeMoney(rawCost);
            if (normalized === null) return;
            const price = recommendedPrice(Number(normalized));

            $('#plnt-express-price').val(
                price === null ? '' : String(price)
            );
        });

        function goToStep(step) {
            currentStep = step;
            clearError();
            $dialog.toggleClass('is-attributes-step', step === 2);

            $modal.find('select.select2-hidden-accessible').each(function () {
                $(this)[selectPlugin]('close');
            });

            $modal.find('.plnt-express-modal__step').each(function () {
                $(this).prop('hidden', Number($(this).data('step')) !== step);
            });

            $modal.find('.plnt-express-modal__step-indicator').each(function () {
                const active = Number($(this).data('step-indicator')) === step;
                $(this).toggleClass('is-active', active);
                if (active) {
                    $(this).attr('aria-current', 'step');
                } else {
                    $(this).removeAttr('aria-current');
                }
            });

            $next.prop('hidden', step !== 1);
            $back.prop('hidden', step !== 2);
            $save.prop('hidden', step !== 2);
            $('#plnt-express-footer-hint').text(step === 1
                ? 'Шаг 1 из 2. Товар будет создан со статусом «Личное».'
                : 'Шаг 2 из 2. Атрибуты необязательны.');
            $modal.find('.plnt-express-modal__content').scrollTop(0);
        }

        function validateBasics() {
            if (!String($('#plnt-express-name').val() || '').trim()) {
                showError('Укажите название товара.');
                $('#plnt-express-name').trigger('focus');
                return false;
            }

            if (!config.isInvoice) {
                const $price = $('#plnt-express-price'), $cost = $('#plnt-express-cost');
                const price = normalizeMoney($price.val());
                if (price === null) {
                    showError('Укажите корректную неотрицательную цену продажи.');
                    $price.trigger('focus');
                    return false;
                }
                $price.val(price);
                if (String($cost.val() || '').trim() !== '') {
                    const cost = normalizeMoney($cost.val());
                    if (cost === null) {
                        showError('Укажите корректную цену закупки.');
                        $cost.trigger('focus');
                        return false;
                    }
                    $cost.val(cost);
                }
            }

            if (!values($categories).length) {
                showError('Выберите хотя бы одну категорию.');
                $categories[selectPlugin]('open');
                return false;
            }

            clearError();
            return true;
        }

        function applyCategoryTags(items) {
            const selected = new Set(($tags.val() || []).map(String));
            const suggestions = new Map((items || []).map(item => [String(item.id), item.text]));
            // Keep manual selections and respect removals while the same tags are suggested.
            for (const id of automaticTags) {
                if (!selected.has(id)) suppressedTags.add(id);
                if (!suggestions.has(id)) selected.delete(id);
            }
            for (const id of suppressedTags) {
                if (!suggestions.has(id) || selected.has(id)) suppressedTags.delete(id);
            }
            const nextAutomatic = new Set();
            for (const [id, label] of suggestions) {
                if (suppressedTags.has(id)) continue;
                if (!selected.has(id)) {
                    if (!$tags.find('option').filter(function () { return this.value === id; }).length) {
                        $tags.append(new Option(label, id, false, false));
                    }
                    selected.add(id);
                    nextAutomatic.add(id);
                } else if (automaticTags.has(id)) {
                    nextAutomatic.add(id);
                }
            }
            automaticTags = nextAutomatic;
            $tags.val(Array.from(selected)).trigger('change');
        }

        function loadLatestSku() {
            const requestId = ++latestSkuRequest;
            const categoryIds = values($categories);
            const $reference = $('#plnt-express-last-sku');
            const $hint = $('#plnt-express-sku-hint');
            const $referenceName = $('#plnt-express-last-sku-name');
            $reference.text('Определяем…');
            $referenceName.text('');
            $hint.text('Определяем артикул по категориям…');
            if (!categoryIds.length) {
                currentPlantCategory = false;
                currentPotCategory = false;
                $reference.text('Выберите категорию');
                $hint.text('Автоматическая нумерация: P, G, L.');
                skuLookupPromise = null;
                applyCategoryTags([]);
                return;
            }
            skuLookupPromise = $.ajax({
                url: config.ajaxUrl,
                method: 'POST',
                dataType: 'json',
                data: {
                    action: 'plnt_express_suggest_sku',
                    nonce: config.nonce,
                    categories: categoryIds,
                },
            }).done(function (response) {
                if (requestId !== latestSkuRequest) return;
                if (!response.success) {
                    $hint.text('Не удалось определить артикул. Введите вручную.');
                    $reference.text('—');
                    return;
                }
                const data = response.data || {};
                applyCategoryTags(data.defaultTags || []);
                $reference.text(data.last || (data.prefix ? 'Пока нет' : '—'));
                $referenceName.text(data.name ? 'Последний товар: ' + data.name : '');
                $referenceName.attr('title', data.name || '');
                currentPlantCategory = Boolean(data.isPlant);
                currentPotCategory = Boolean(data.isPot);
                if (currentStep === 2) refreshCategoryPresets();
                $hint.text(data.prefix ? data.prefix + ' · следующий: ' + data.next : 'Артикул — вручную.');
                if (data.next && (!$('#plnt-express-sku').val() || skuAutomaticallyFilled)) {
                    $('#plnt-express-sku').val(data.next);
                    skuAutomaticallyFilled = true;
                } else if (!data.next && skuAutomaticallyFilled) {
                    $('#plnt-express-sku').val('');
                    skuAutomaticallyFilled = false;
                }
            }).fail(function () {
                if (requestId === latestSkuRequest) {
                    $hint.text('Не удалось определить артикул. Введите вручную.');
                    $reference.text('—');
                }
            });
        }

        let currentPlantCategory = false;
        let currentPotCategory = false;
        function addPresets(presets, $afterRow = null) {
            let $previous = $afterRow;
            (presets || []).forEach(function (preset) {
                let $row = $();
                if (preset.type === 'custom') {
                    $row = findCustomAttributeRow(preset.name);
                    if (!$row.length) {
                        $row = makeCustomAttributeRow(preset.name, preset.visible, true);
                    }
                } else if (preset.type === 'global' && preset.taxonomy) {
                    $row = findAttributeRow(preset.taxonomy);
                    if (!$row.length) {
                        $row = makeAttributeRow(preset.taxonomy, preset.visible);
                    }
                }
                if ($previous && $previous.length && $row.length) {
                    if (!$row.prev().is($previous)) {
                        $row.insertAfter($previous);
                    }
                    $previous = $row;
                }
            });
        }

        function refreshCategoryPresets() {
            if (currentPlantCategory) {
                addPresets(config.presetAttributes);
                const height = (config.presetAttributes || []).find(preset => preset.type === 'global' && preset.taxonomy === 'pa_size');
                const $height = height ? findAttributeRow(height.taxonomy) : $();
                const $heightText = findCustomAttributeRow('Высота растения');
                if ($height.length && $heightText.length && !$heightText.prev().is($height)) {
                    $heightText.insertAfter($height);
                }
            }
            if (currentPotCategory) addPresets((config.potPresetAttributes || {}).base);
            refreshPotConditionalPresets();
        }

        function isYes(value) {
            return String(value || '').trim().toLocaleLowerCase('ru') === 'да';
        }

        function removeEmptyConditionalPresets(presets) {
            (presets || []).forEach(function (preset) {
                if (preset.type !== 'custom') return;
                const $row = findCustomAttributeRow(preset.name);
                if ($row.length && !$row.find('.plnt-express-modal__custom-value').val().trim()) {
                    $row.remove();
                }
            });
        }

        function refreshPotConditionalPresets() {
            if (!currentPotCategory) return;
            const groups = config.potPresetAttributes || {};
            const $autowatering = findAttributeRow('pa_avtopoliv').find('.plnt-express-modal__attribute-terms');
            const autowateringYes = $autowatering.find('option:selected').toArray().some(function (option) {
                return isYes(option.text) || isYes(option.value);
            });
            const $technicalRow = findAttributeRow('pa_teh-gorshok');
            const technicalYes = $technicalRow.find('.plnt-express-modal__attribute-terms option:selected').toArray().some(function (option) {
                return String(option.text || '').trim().toLocaleLowerCase('ru') === 'есть';
            });

            if (autowateringYes) addPresets(groups.avtopoliv, findAttributeRow('pa_avtopoliv'));
            else removeEmptyConditionalPresets(groups.avtopoliv);

            if (technicalYes) addPresets(groups.technical_pot, $technicalRow);
            else removeEmptyConditionalPresets(groups.technical_pot);
        }

        function setBusy(state) {
            busy = state;
            $save.prop('disabled', state).text(state ? 'Сохраняем…' : 'Сохранить товар');
            $next.prop('disabled', state);
            $back.prop('disabled', state);
            $('#plnt-express-import-attributes, #plnt-express-add-attribute, #plnt-express-add-custom-attribute').prop('disabled', state);
            $form.find('input, select').prop('disabled', state);
            if (config.isInvoice) $('#plnt-express-cost,#plnt-express-price').prop('disabled', true).val('0');

            if (!state) {
                $attributes.find('.plnt-express-modal__attribute-terms').each(function () {
                    const $row = $(this).closest('.plnt-express-modal__attribute-row');
                    const taxonomy = $row.find('.plnt-express-modal__attribute-taxonomy').val();
                    $(this).prop('disabled', !taxonomy || !!$row.data('termsLoading'));
                });
            }
        }

        function openModal() {
            $modal.prop('hidden', false);
            $('body').addClass('plnt-express-open');
            $dialog.trigger('focus');
            $('#plnt-express-name').trigger('focus');
        }

        function closeModal() {
            if (busy || importing) {
                return;
            }

            $modal.prop('hidden', true);
            $('body').removeClass('plnt-express-open');
            $(document).trigger('plnt:express-closed');
            if ($openButton) {
                $openButton.trigger('focus');
            }
        }

        function initializeTermSelect($select, taxonomy, placeholder) {
            $select[selectPlugin]({
                width: '100%',
                placeholder: placeholder,
                allowClear: false,
                dropdownParent: $modal,
                minimumInputLength: 0,
                ajax: {
                    url: config.ajaxUrl,
                    dataType: 'json',
                    delay: 250,
                    cache: true,
                    data: function (params) {
                        return {
                            action: 'plnt_express_search_terms',
                            nonce: config.nonce,
                            taxonomy: typeof taxonomy === 'function' ? taxonomy() : taxonomy,
                            search: params.term || '',
                        };
                    },
                    processResults: function (response) {
                        return {
                            results: response && response.success && response.data
                                ? response.data.results || []
                                : [],
                        };
                    },
                },
            });
        }

        initializeTermSelect($categories, 'product_cat', 'Поиск категорий…');

        // Метки: весь список с визуальными чекбоксами и локальным поиском.
        // Загружаем один раз при первом открытии, чтобы не замедлять появление модалки.
        let tagsLoaded = false;
        let tagsLoading = null;
        $tags[selectPlugin]({
            width: '100%',
            placeholder: 'Выберите метки…',
            dropdownParent: $modal,
            closeOnSelect: false,
            minimumResultsForSearch: 0,
            templateResult: function (item) {
                if (!item.id) return item.text;
                return $('<span class="plnt-express-tag-option"/>')
                    .append($('<span class="plnt-express-tag-option__checkbox" aria-hidden="true"/>'))
                    .append($('<span/>').text(item.text));
            },
        });

        $tags.on('select2:opening', function (event) {
            if (tagsLoaded) return;
            event.preventDefault();
            if (tagsLoading) return;

            tagsLoading = $.ajax({
                url: config.ajaxUrl,
                method: 'GET',
                dataType: 'json',
                data: {
                    action: 'plnt_express_search_terms',
                    nonce: config.nonce,
                    taxonomy: 'product_tag',
                    search: '',
                    all: '1',
                },
            }).done(function (response) {
                if (!response.success) {
                    showError('Не удалось загрузить метки. Попробуйте открыть список снова.');
                    return;
                }
                (response.data.results || []).forEach(function (item) {
                    if (!$tags.find('option').filter(function () { return this.value === String(item.id); }).length) {
                        $tags.append(new Option(item.text, String(item.id), false, false));
                    }
                });
                tagsLoaded = true;
                $tags[selectPlugin]('open');
            }).fail(function () {
                showError('Не удалось загрузить метки. Попробуйте открыть список снова.');
            }).always(function () {
                tagsLoading = null;
            });
        });
        if (!$brands.prop('disabled')) {
            initializeTermSelect($brands, 'product_brand', 'Поиск брендов…');
        }

        $tags.on('select2:unselect', function (event) {
            const id = String(event.params.data.id);
            if (automaticTags.has(id)) suppressedTags.add(id);
            automaticTags.delete(id);
        }).on('select2:select', function (event) {
            suppressedTags.delete(String(event.params.data.id));
        });
        $categories.on('change', loadLatestSku);
        $('#plnt-express-sku').on('input', function () { skuAutomaticallyFilled = false; });

        // Загружаем значения глобального атрибута один раз, затем SelectWoo ищет локально.
        function loadAttributeTerms($row, taxonomy) {
            const $terms = $row.find('.plnt-express-modal__attribute-terms');
            const $status = $row.find('.plnt-express-modal__term-status');
            const token = Number($row.data('termsToken') || 0) + 1;
            $row.data('termsToken', token);

            if (!taxonomy) {
                $row.data('termsLoading', false);
                $terms.prop('disabled', true);
                $status.text('');
                return;
            }

            $row.data('termsLoading', true);
            $terms.prop('disabled', true);
            $status.text('Загружаем значения…');

            if (!attributeOptionsCache[taxonomy]) {
                attributeOptionsCache[taxonomy] = $.ajax({
                    url: config.ajaxUrl,
                    method: 'GET',
                    dataType: 'json',
                    data: {
                        action: 'plnt_express_search_terms',
                        nonce: config.nonce,
                        taxonomy: taxonomy,
                        search: '',
                        all: '1',
                    },
                }).then(function (response) {
                    if (!response.success) {
                        throw new Error(response.data && response.data.message || 'Ошибка загрузки значений.');
                    }
                    return response.data.results || [];
                });

                attributeOptionsCache[taxonomy].fail(function () {
                    delete attributeOptionsCache[taxonomy];
                });
            }

            attributeOptionsCache[taxonomy].done(function (options) {
                if ($row.data('termsToken') !== token || !$row.parent().length) {
                    return;
                }

                const selected = ($terms.val() || []).map(String);
                const selectedOptions = {};
                $terms.find('option:selected').each(function () {
                    selectedOptions[this.value] = this.text;
                });
                $terms.empty();

                options.forEach(function (item) {
                    const id = String(item.id);
                    $terms.append(new Option(item.text, id, false, selected.includes(id)));
                    delete selectedOptions[id];
                });

                Object.keys(selectedOptions).forEach(function (id) {
                    $terms.append(new Option(selectedOptions[id], id, false, true));
                });

                $row.data('termsLoading', false);
                $terms.prop('disabled', false).trigger('change');
                $status.text('');
            }).fail(function () {
                if ($row.data('termsToken') !== token || !$row.parent().length) {
                    return;
                }

                $row.data('termsLoading', false);
                $terms.prop('disabled', false);
                $status.text('Не удалось загрузить список. Смените атрибут и выберите его снова.');
            });
        }

        function renderAttributeOptions($select) {
            $select.append(new Option('Выберите атрибут', '', true, true));

            config.attributes.forEach(function (attribute) {
                $select.append(new Option(attribute.label, attribute.taxonomy));
            });
        }

        function makeVisibilityField(visible) {
            const $label = $('<label class="plnt-express-modal__attribute-visible"/>');
            const $checkbox = $('<input type="checkbox" class="plnt-express-modal__attribute-visible-input"/>')
                .prop('checked', visible !== false);
            return $label.append($checkbox, $('<span/>').text('Отображать на странице'));
        }

        function makeAttributeRow(taxonomy, visible = true) {
            const $row = $('<div class="plnt-express-modal__attribute-row"/>');
            const $attributeField = $('<div class="plnt-express-modal__field"/>');
            const $termField = $('<div class="plnt-express-modal__field"/>');
            const $taxonomy = $('<select class="plnt-express-modal__attribute-taxonomy" aria-label="Атрибут"/>');
            const $terms = $('<select class="plnt-express-modal__attribute-terms" multiple aria-label="Значения атрибута"/>');
            const $termStatus = $('<span class="description plnt-express-modal__term-status"/>');
            const $remove = $('<button type="button" class="plnt-express-modal__attribute-remove" aria-label="Удалить атрибут" title="Удалить атрибут"><svg viewBox="0 0 20 20" aria-hidden="true" focusable="false"><path d="M5 5l10 10M15 5L5 15" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/></svg></button>');

            renderAttributeOptions($taxonomy);
            $attributeField.append($('<label/>').text('Атрибут'), $taxonomy);
            $termField.append($('<label/>').text('Значения'), $terms, $termStatus);
            $row.append($attributeField, $termField, makeVisibilityField(visible), $remove);
            $attributes.append($row);

            $taxonomy[selectPlugin]({
                width: '100%',
                dropdownParent: $modal,
                placeholder: 'Выберите атрибут',
            });

            $terms[selectPlugin]({
                width: '100%',
                dropdownParent: $modal,
                placeholder: 'Поиск значений…',
                closeOnSelect: false,
            });
            $terms.prop('disabled', true);

            if (taxonomy) {
                $taxonomy.val(taxonomy).trigger('change');
            }

            return $row;
        }

        function makeCustomAttributeRow(name = '', visible = true, preset = false) {
            const $row = $('<div class="plnt-express-modal__attribute-row plnt-express-modal__attribute-row--custom"/>');
            const $nameField = $('<div class="plnt-express-modal__field"/>');
            const $valueField = $('<div class="plnt-express-modal__field"/>');
            const $name = $('<input type="text" class="plnt-express-modal__custom-name" maxlength="100" placeholder="Название атрибута" aria-label="Название произвольного атрибута"/>').val(name);
            const $value = $('<input type="text" class="plnt-express-modal__custom-value" maxlength="255" placeholder="Произвольное значение" aria-label="Значение произвольного атрибута"/>');
            const $remove = $('<button type="button" class="plnt-express-modal__attribute-remove" aria-label="Удалить атрибут" title="Удалить атрибут"><svg viewBox="0 0 20 20" aria-hidden="true" focusable="false"><path d="M5 5l10 10M15 5L5 15" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/></svg></button>');
            if (preset) $row.data('presetName', name);
            $nameField.append($name);
            $valueField.append($value);
            $row.append($nameField, $valueField, makeVisibilityField(visible), $remove);
            $attributes.append($row);
            return $row;
        }

        function findCustomAttributeRow(name) {
            return $attributes.children('.plnt-express-modal__attribute-row--custom').filter(function () {
                return $(this).data('presetName') === name;
            }).first();
        }

        function findAttributeRow(taxonomy) {
            return $attributes.children('.plnt-express-modal__attribute-row').filter(function () {
                return $(this).find('.plnt-express-modal__attribute-taxonomy').val() === taxonomy;
            }).first();
        }

        $attributes.on('change', '.plnt-express-modal__attribute-taxonomy', function () {
            const $row = $(this).closest('.plnt-express-modal__attribute-row');
            const taxonomy = $(this).val();
            const $other = findAttributeRow(taxonomy);

            if (taxonomy && $other.length && !$other.is($row)) {
                showError('Атрибут уже добавлен. Укажите дополнительные значения в существующей строке.');
                $(this).val('').trigger('change.select2');
                $row.find('.plnt-express-modal__attribute-terms').empty().trigger('change');
                loadAttributeTerms($row, '');
                return;
            }

            $row.find('.plnt-express-modal__attribute-terms').empty().trigger('change');
            loadAttributeTerms($row, taxonomy);
        });

        $attributes.on('change', '.plnt-express-modal__attribute-terms', refreshPotConditionalPresets);

        $attributes.on('click', '.plnt-express-modal__attribute-remove', function () {
            const $row = $(this).closest('.plnt-express-modal__attribute-row');
            $row.find('select').each(function () {
                $(this)[selectPlugin]('destroy');
            });
            $row.remove();
        });

        $('#plnt-express-add-attribute').on('click', function () {
            makeAttributeRow('');
        });

        $('#plnt-express-add-custom-attribute').on('click', function () {
            makeCustomAttributeRow();
        });

        $('#plnt-express-import-attributes').on('click', async function () {
            if (importing || busy) {
                return;
            }

            const categories = values($categories);

            if (!categories.length) {
                showError('Для загрузки атрибутов сначала выберите категории.');
                return;
            }

            clearError();
            importing = true;
            $save.prop('disabled', true);
            $back.prop('disabled', true);
            $importStatus.text('Получаем атрибуты…');
            $(this).prop('disabled', true);

            try {
                const response = await $.ajax({
                    url: config.ajaxUrl,
                    method: 'POST',
                    dataType: 'json',
                    data: {
                        action: 'plnt_express_import_attributes',
                        nonce: config.nonce,
                        categories: categories,
                    },
                });

                if (!response.success) {
                    throw new Error(response.data && response.data.message || 'Не удалось загрузить атрибуты.');
                }

                if (categories.join(',') !== values($categories).join(',')) {
                    $importStatus.text('Категории изменились. Нажмите «Подтянуть» ещё раз.');
                    return;
                }

                const attributes = response.data.attributes || [];

                attributes.forEach(function (attribute) {
                    let $row = findAttributeRow(attribute.taxonomy);

                    if (!$row.length) {
                        $row = makeAttributeRow(attribute.taxonomy);
                    }

                    const $terms = $row.find('.plnt-express-modal__attribute-terms');
                    $terms.find('option').prop('selected', false);

                    attribute.terms.forEach(function (term) {
                        const $existing = $terms.find('option').filter(function () {
                            return this.value === String(term.id);
                        });

                        if ($existing.length) {
                            $existing.prop('selected', true);
                        } else {
                            $terms.append(new Option(term.text, term.id, false, true));
                        }
                    });

                    $terms.trigger('change');
                });

                $importStatus.text(attributes.length
                    ? 'Подтянуто атрибутов: ' + attributes.length + '. Значения можно изменить.'
                    : 'У выбранных категорий нет настроенных атрибутов.');
            } catch (error) {
                showError(error.responseJSON && error.responseJSON.data && error.responseJSON.data.message
                    || error.message || 'Ошибка загрузки атрибутов.');
                $importStatus.text('');
            } finally {
                importing = false;
                $save.prop('disabled', false);
                $back.prop('disabled', false);
                $(this).prop('disabled', false);
            }
        });

        function collectAttributes() {
            const result = [];

            $attributes.children('.plnt-express-modal__attribute-row').each(function () {
                const $row = $(this);
                const visible = $row.find('.plnt-express-modal__attribute-visible-input').prop('checked');
                if ($row.hasClass('plnt-express-modal__attribute-row--custom')) {
                    const name = String($row.find('.plnt-express-modal__custom-name').val() || '').trim();
                    const value = String($row.find('.plnt-express-modal__custom-value').val() || '').trim();
                    if (name && value) result.push({type: 'custom', name, value, visible});
                } else {
                    const taxonomy = $row.find('.plnt-express-modal__attribute-taxonomy').val();
                    const ids = values($row.find('.plnt-express-modal__attribute-terms'));
                    if (taxonomy && ids.length) {
                        result.push({type: 'global', taxonomy, terms: [...new Set(ids)], visible});
                    }
                }
            });

            return result;
        }

        function resetForm() {
            $form[0].reset();
            skuAutomaticallyFilled = false;
            priceManuallyEdited = false;
            currentPlantCategory = false;
            currentPotCategory = false;
            automaticTags.clear();
            suppressedTags.clear();
            loadLatestSku();
            $categories.val(null).trigger('change');
            $tags.val(null).trigger('change');

            $attributes.find('select').each(function () {
                $(this)[selectPlugin]('destroy');
            });
            $attributes.empty();
            $brands.val(null).trigger('change');
            $importStatus.text('');
            clearError();
            $('#plnt-express-success').prop('hidden', true);
            $form.prop('hidden', false);
            goToStep(1);
        }

        $next.on('click', async function () {
            if (busy || importing || !validateBasics()) return;
            if (skuLookupPromise) {
                try { await skuLookupPromise; } catch (ignored) { /* Поле SKU можно заполнить вручную. */ }
            }
            goToStep(2);
            refreshCategoryPresets();
        });

        $back.on('click', function () {
            if (!busy && !importing) {
                goToStep(1);
            }
        });

        $form.on('submit', async function (event) {
            event.preventDefault();

            if (busy || importing) {
                return;
            }

            if (currentStep === 1) {
                if (validateBasics()) {
                    if (skuLookupPromise) { try { await skuLookupPromise; } catch (ignored) {} }
                    goToStep(2);
                    refreshCategoryPresets();
                }
                return;
            }

            if (skuLookupPromise) { try { await skuLookupPromise; } catch (ignored) {} }
            if (busy || importing) return;
            const categories = values($categories);

            if (!categories.length) {
                showError('Выберите хотя бы одну категорию.');
                return;
            }

            clearError();
            setBusy(true);

            try {
                const response = await $.ajax({
                    url: config.ajaxUrl,
                    method: 'POST',
                    dataType: 'json',
                    timeout: 60000,
                    data: {
                        action: 'plnt_express_create_product',
                        nonce: config.nonce,
                        name: $('#plnt-express-name').val(),
                        sku: $('#plnt-express-sku').val(),
                        latin_name: $('#plnt-express-latin').val(),
                        price: config.isInvoice ? '0' : $('#plnt-express-price').val(),
                        categories: categories,
                        tags: values($tags),
                        brands: values($brands),
                        weight: $('#plnt-express-weight').val(),
                        attributes: JSON.stringify(collectAttributes()),
                    },
                });

                if (!response.success) {
                    throw new Error(response.data && response.data.message || 'Не удалось создать товар.');
                }

                $('#plnt-express-edit-link').attr('href', response.data.editUrl);
                $('#plnt-express-success-message').text('Статус: «Личное». ' + response.data.message);
                $form.prop('hidden', true);
                $dialog.removeClass('is-attributes-step');
                $('#plnt-express-success').prop('hidden', false);
                // Сразу подставляем созданный товар в строку открытой накладной.
                $(document).trigger('plnt:express-created', [Object.assign({}, response.data, {
                    name: String($('#plnt-express-name').val() || '').trim(),
                    sku: String(response.data.sku || '').trim(),
                })]);
            } catch (error) {
                showError(error.responseJSON && error.responseJSON.data && error.responseJSON.data.message
                    || error.message || 'Ошибка сохранения товара.');
            } finally {
                setBusy(false);
            }
        });

        if ($openButton) {
            $openButton.on('click', function () {
                resetForm();
                openModal();
            });
        }

        // Открытие из редактора приходной накладной, без навигации и перезагрузки.
        $(document).on('plnt:express-open', function (event, options) {
            if (busy || importing) return;
            resetForm();
            if (options && options.name) {
                $('#plnt-express-name').val(String(options.name));
            }
            openModal();
        });

        $('#plnt-express-add-another').on('click', function () {
            resetForm();
            $('#plnt-express-name').trigger('focus');
        });

        $modal.on('click', '.plnt-express-modal__close, .plnt-express-modal__cancel, .plnt-express-modal__backdrop', closeModal);

        $(document).on('keydown', function (event) {
            if (event.key === 'Escape' && !$modal.prop('hidden') && !$modal.find('.select2-container--open').length && !event.isDefaultPrevented()) {
                closeModal();
            }
        });
    });
})(jQuery);
