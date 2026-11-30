import 'package:flutter/material.dart';

/// Native placeholder until the hosted Penalty Nations game service is configured.
Future<void> showPenaltyNationsGame(BuildContext context, {required Future<String> sessionToken}) {
  return showModalBottomSheet<void>(
    context: context,
    isScrollControlled: true,
    useSafeArea: true,
    backgroundColor: Colors.transparent,
    builder: (sheetContext) => SizedBox(
      height: MediaQuery.of(sheetContext).size.height * .92,
      child: ClipRRect(
        borderRadius: const BorderRadius.vertical(top: Radius.circular(24)),
        child: Container(
          color: const Color(0xFF0D0C13),
          padding: const EdgeInsets.all(24),
          child: Column(mainAxisAlignment: MainAxisAlignment.center, children: [
            const Icon(Icons.sports_soccer_rounded, color: Color(0xFFE9C46A), size: 56),
            const SizedBox(height: 16),
            const Text('Penalty Nations Cup', style: TextStyle(color: Color(0xFFE9C46A), fontSize: 22, fontWeight: FontWeight.bold)),
            const SizedBox(height: 12),
            const Text('اللعبة متاحة حالياً داخل تطبيق الويب فقط.', style: TextStyle(color: Colors.white70), textAlign: TextAlign.center),
            const SizedBox(height: 24),
            ElevatedButton(onPressed: () => Navigator.of(sheetContext).pop(), child: const Text('إغلاق')),
          ]),
        ),
      ),
    ),
  );
}
