/*
 * The home carousel form: the Country picker only matters when the carousel is shown in a country. select2 raises `change` through jQuery,
 * so the listener is $(el).on('change'), not addEventListener. No word here is spelled in a language.
 */
(function (w, d) {
    'use strict';

    function toggleCountriesField() {
        var displayAt = d.querySelector('select[name="display_at[]"]');
        var countries = d.querySelector('select[name="country_ids[]"]');
        var countriesField = countries ? countries.closest('.form-group') : null;
        if (!displayAt || !countriesField) return;
        var values = Array.from(displayAt.selectedOptions).map(function (o) { return o.value; });
        countriesField.style.display = values.indexOf('country') !== -1 ? 'block' : 'none';
    }

    function bind() {
        var displayAt = d.querySelector('select[name="display_at[]"]');
        if (!displayAt) return;
        w.jQuery(displayAt).off('change.bannersForm').on('change.bannersForm', toggleCountriesField);
        toggleCountriesField();
    }

    // the panel layout loads this file once; a pjax visit to the form does not load it again, so the form is bound on every page end too
    w.panelReady(bind);
    w.jQuery(d).off('pjax:end.bannersForm').on('pjax:end.bannersForm', bind);
})(window, document);
