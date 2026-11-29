import 'dart:async';
import 'package:flutter/material.dart';

/// Stub launcher for non-web environments (Android, iOS).
/// Displays a smooth modal sheet consistent with Food Wheel design.
Future<void> showChickenRoadGame(BuildContext context, {required Future<String> sessionToken}) {
  return showModalBottomSheet<void>(
    context: context,
    isScrollControlled: true,
    useSafeArea: true,
    isDismissible: true,
    enableDrag: true,
    backgroundColor: Colors.transparent,
    barrierColor: Colors.black54,
    builder: (sheetContext) => SizedBox(
      height: MediaQuery.of(sheetContext).size.height * 0.92,
      child: ClipRRect(
        borderRadius: const BorderRadius.vertical(top: Radius.circular(24)),
        child: Container(
          color: const Color(0xFF0D0C13),
          padding: const EdgeInsets.all(24),
          child: Column(
            mainAxisAlignment: MainAxisAlignment.center,
            children: [
              const Icon(Icons.videogame_asset_rounded, color: Color(0xFFE9C46A), size: 56),
              const SizedBox(height: 16),
              const Text(
                'Chicken Road 🐔',
                style: TextStyle(
                  color: Color(0xFFE9C46A),
                  fontSize: 22,
                  fontWeight: FontWeight.bold,
                ),
              ),
              const SizedBox(height: 12),
              const Text(
                'لعبة عبور الدجاجة مفعلة بالكامل على الويب عبر السيرفر الآمن.',
                style: TextStyle(color: Colors.white70, fontSize: 14),
                textAlign: TextAlign.center,
              ),
              const SizedBox(height: 24),
              ElevatedButton(
                style: ElevatedButton.styleFrom(
                  backgroundColor: const Color(0xFFE9C46A),
                  foregroundColor: const Color(0xFF14102E),
                  shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(14)),
                  padding: const EdgeInsets.symmetric(horizontal: 28, vertical: 12),
                ),
                onPressed: () => Navigator.of(sheetContext).pop(),
                child: const Text('إغلاق', style: TextStyle(fontWeight: FontWeight.bold)),
              ),
            ],
          ),
        ),
      ),
    ),
  );
}
