import 'dart:async';
import 'package:general/src/core/services/notification/notification_service.dart';
import 'dart:convert';
import 'dart:developer';
import 'dart:io';
import 'dart:math' as math;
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

bool isVideoFile(String path) {
  final videoExtensions = [
    '.mp4',
    '.mov',
    '.avi',
    '.wmv',
    '.flv',
    '.mkv',
    '.webm',
    '.3gp',
    '.mpeg'
  ];

  final extension = path.toLowerCase().split('.').last;
  return videoExtensions.any((ext) => ext.replaceFirst('.', '') == extension);
}

bool isSvgaFile(String filePath) {
  return filePath.toLowerCase().contains('.svga') ||
      filePath.toLowerCase().contains('.zz') ||
      filePath.toLowerCase().contains('.zzz');
}
