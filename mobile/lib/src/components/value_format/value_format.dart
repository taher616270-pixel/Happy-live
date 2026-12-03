import 'dart:async';
import 'package:general/src/core/services/notification/notification_service.dart';
import 'dart:convert';
import 'dart:developer';
import 'dart:io';
import 'package:device_info_plus/device_info_plus.dart';
import 'package:firebase_crashlytics/firebase_crashlytics.dart';
import 'package:firebase_messaging/firebase_messaging.dart';
import 'package:flutter/cupertino.dart';
import 'package:flutter_image_compress/flutter_image_compress.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/core/entities/my_data_entity.dart';
import 'package:general/src/core/entities/user_entity.dart';
import 'package:path/path.dart' as path;
import 'package:path_provider/path_provider.dart';
import 'package:platform_device_id_plus/platform_device_id.dart';
import 'package:url_launcher/url_launcher.dart';

String formatDate(String dateString, {String? locale}) {
  final DateTime dateTime = DateTime.parse(dateString);
  final DateFormat formatter = DateFormat.yMMMMd(locale ?? AppLanguage.code);
  return formatter.format(dateTime);
}

String formatTime(String dateStr) {
  if (dateStr.trim().isEmpty) return '';

  String languageCode = AppLanguage.code;

  try {
    DateTime date;
    String trimmed = dateStr.trim();

    if (trimmed.contains('AM') || trimmed.contains('PM')) {
      date = DateTime.tryParse(trimmed) ??
          DateFormat('yyyy-MM-dd hh:mm:ss a', 'en_US').parse(trimmed);
    } else {
      // tryParse first: the API returns ISO-8601 with a Z suffix, which
      // DateFormat('yyyy-MM-dd HH:mm:ss') throws on - and the outer catch
      // then renders the raw timestamp to the user. Its sibling below
      // already reads both shapes; this one did not.
      date = DateTime.tryParse(trimmed) ??
          DateFormat('yyyy-MM-dd HH:mm:ss').parse(trimmed);
    }

    // Convert UTC to local time
    if (!date.isUtc) {
      date = DateTime.utc(date.year, date.month, date.day, date.hour,
          date.minute, date.second);
    }
    date = date.toLocal();

    // Format in the user's actual language. intl only ships data for the
    // locales initialised at startup, so fall back rather than throw when a
    // newly added language has none yet.
    try {
      return DateFormat('yyyy-MM-dd hh:mm a', languageCode).format(date);
    } catch (_) {
      // intl throws when a locale has no date symbols loaded yet. Degrading
      // to English beats degrading to a raw timestamp.
      return DateFormat('yyyy-MM-dd hh:mm a', AppLanguage.fallbackCode)
          .format(date);
    }
  } catch (_) {
    return dateStr;
  }
}

String formattedTime({required int seconds}) {
  int sec = seconds % 60;
  int min = (seconds / 60).floor();
  String minute = min.toString().length <= 1 ? "0$min" : "$min";
  String second = sec.toString().length <= 1 ? "0$sec" : "$sec";
  return "$minute : $second";
}

/// The app's one short form (see [AppNum.compact]): rounds to one decimal.
String convertToAbbreviatedString(dynamic input) => AppNum.compact(input);

int convertFromAbbreviatedString(String value) {
  const Map<String, int> abbreviations = {
    'Q': 1000000000000000, // Quadrillion
    'T': 1000000000000, // Trillion
    'B': 1000000000, // Billion
    'M': 1000000, // Million
    'K': 1000, // Thousand
  };

  final RegExp regex = RegExp(r'^(\d+\.?\d*)([QTBMK]?)$');
  final match = regex.firstMatch(value);

  if (match != null) {
    double number = double.parse(match.group(1)!);
    String suffix = match.group(2)!;

    return (number * (abbreviations[suffix] ?? 1)).toInt();
  }

  return 0; // Return null for invalid inputs
}

String capitalizeFirstLetter(String? text) {
  if (text == null || text.isEmpty) return text ?? "";
  return text[0].toUpperCase() + text.substring(1);
}
