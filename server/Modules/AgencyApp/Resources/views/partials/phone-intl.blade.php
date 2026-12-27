{{-- The agency phone field (#phone-input + phone_code): the country-code picker. Included by the agency forms through $form->html(); a pjax visit renders it again. --}}
<script>
(function () {
    function initPhone() {
        var input = document.querySelector('#phone-input');
        if (!input || input.classList.contains('iti-initialized')) return;
        if (typeof window.intlTelInput !== 'function') { setTimeout(initPhone, 150); return; }

        var form = input.closest('form');
        var hidden = form ? form.querySelector("input[name='phone_code']") : null;
        if (!hidden && form) {
            hidden = document.createElement('input');
            hidden.type = 'hidden';
            hidden.name = 'phone_code';
            form.appendChild(hidden);
        }

        var iti = window.intlTelInput(input, {separateDialCode: true, preferredCountries: ['eg'], utilsScript: '/vendor/intl-tel-input/js/utils.js'});
        input.classList.add('iti-initialized');
        if (input.value && hidden.value) iti.setNumber(hidden.value + input.value);

        var sync = function () { hidden.value = '+' + iti.getSelectedCountryData().dialCode; };
        input.addEventListener('countrychange', sync);
        if (form) form.addEventListener('submit', function () { sync(); input.value = input.value.replace(/\s/g, ''); });
    }

    setTimeout(initPhone, 200);
})();
</script>
