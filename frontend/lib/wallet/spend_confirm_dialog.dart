import 'package:flutter/material.dart';

import '../theme/app_themes.dart';

/// SpendGuard.confirm (wallet 1.26.1): «تأكيد الشراء» with السعر /
/// رصيدك / الرصيد بعد الشراء, or «كوينز غير كافية» with the missing
/// amount. Returns true only when the user confirms an affordable buy.
Future<bool> showSpendConfirm(
  BuildContext context, {
  required int price,
  required int balance,
  String title = 'تأكيد الشراء',
}) async {
  final enough = balance >= price;
  final result = await showDialog<bool>(
    context: context,
    builder: (context) => Directionality(
      textDirection: TextDirection.rtl,
      child: AlertDialog(
        title: Text(enough ? title : 'كوينز غير كافية'),
        content: Column(
          mainAxisSize: MainAxisSize.min,
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            Row(children: [
              Image.asset('assets/wallet/coin.png', width: 22, height: 22),
              const SizedBox(width: 8),
              Text(price == 0 ? 'مجاني' : 'السعر: $price كوينز',
                  style: TextStyle(color: HL.text)),
            ]),
            const SizedBox(height: 8),
            Text('رصيدك: $balance كوينز',
                style: TextStyle(color: HL.textSecondary)),
            const SizedBox(height: 4),
            if (enough)
              Text('الرصيد بعد الشراء: ${balance - price} كوينز',
                  style: TextStyle(color: HL.textSecondary))
            else
              Text('تحتاج ${price - balance} كوينز إضافية',
                  style: const TextStyle(color: Color(0xFFE53E4D))),
          ],
        ),
        actions: [
          TextButton(
              onPressed: () => Navigator.pop(context, false),
              child: const Text('إلغاء')),
          if (enough)
            ElevatedButton(
                onPressed: () => Navigator.pop(context, true),
                child: const Text('تأكيد الشراء')),
        ],
      ),
    ),
  );
  return result == true;
}
