<?php

return [
    'referrer_commission_percentage'      => 'عمولة الداعي (%)',
    'referrer_commission_percentage_help' => 'نسبة ما ينفقه المستخدم المدعو وتذهب للداعي، طوال مدة العمولة أدناه.',
    'commission_duration_days'            => 'مدة العمولة (أيام)',
    'commission_duration_days_help'       => 'المدة التي يستمر فيها الداعي بكسب عمولة من المدعو. الصفر يعني بلا حد زمني.',
    'withdrawal_limit'                    => 'حد السحب (كوينز)',
    'withdrawal_limit_help'               => 'أقصى مبلغ يمكن للمستخدم سحبه من أرباح الدعوات.',
    'rules_text'                          => 'شروط الدعوة',
    'rules_text_help'                     => 'نص الشروط الذي يظهر في شاشة الدعوة داخل التطبيق. يُكتب مرة واحدة باللغة الافتراضية، وباقي اللغات من صفحة الترجمة.',
    'rules_translate_link'                => 'ترجمة إلى باقي اللغات',
    'saved_successfully'                  => 'تم حفظ إعدادات الدعوة.',

    // Replies of GET add-code-invitation. The app shows `message` as-is;
    // `data.reason` carries the same name as the key.
    'stopped'                             => 'أكواد الدعوة موقوفة حاليًا، حاول لاحقًا.',
    'device_in_use'                       => 'هذا الجهاز استخدم كود دعوة من قبل.',
    'user_not_found'                      => 'لا يوجد مستخدم بهذا الكود، تأكد منه وحاول مجددًا.',
    'self_code'                           => 'لا يمكنك استخدام كود الدعوة الخاص بك.',
    'validation_failed'                   => 'يمكن إدخال كود الدعوة خلال أول 48 ساعة من إنشاء حسابك فقط.',
    'already_registered'                  => 'سبق أن استخدمت كود دعوة.',
    'success'                             => 'تم قبول كود الدعوة.',
    'stop_for_all'                        => 'غلق كود الدعوة للجميع:',
    'extract_success'                     => 'تمت إضافة :coins كوينز إلى رصيدك.',
    'extract_empty'                       => 'ليس لديك دخل من الدعوات لاستخراجه بعد.',
    'extract_limit_exceeded'              => 'المبلغ التالي أكبر من الحد المسموح للاستخراج في كل عملية، وهو :limit كوينز.',
    'extract_ceiling'                     => 'رصيدك مرتفع جدًا لإضافة هذا الدخل. لم يُخصم منه شيء، حاول لاحقًا.',
];
