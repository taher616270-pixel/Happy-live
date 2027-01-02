import 'dart:convert';
import 'dart:io';

import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/index.dart' show AppToast;
import 'package:general/src/features/family/data/model/show_family_model.dart';
import 'package:general/src/features/family/presentation/manger_family/bloc/manager_family_bloc.dart';
import 'package:general/src/features/family/presentation/manger_family/view/manger_family_page.dart';
import 'package:get_it/get_it.dart';

import 'family_walk_harness.dart';

const _picker = MethodChannel('miguelruivo.flutter.plugins.filepicker');

class _ChosenBloc extends ManagerFamilyBloc {
  _ChosenBloc() : super(createFamilyUseCase: GetIt.instance(), editFamilyUC: GetIt.instance());

  // ignore: invalid_use_of_visible_for_testing_member, invalid_use_of_protected_member
  void choose(String path) => emit(state.copyWith(pathImage: path));
}

/// The family form tells what went wrong as an error, and a picture that was already chosen stays when picking another one
/// is cancelled or fails.
void main() {
  late String chosen;

  setUp(() {
    walkSetUp(familyId: 5);
    AppToast.resetForTest();
    GetIt.instance.unregister<ManagerFamilyBloc>();
    GetIt.instance.registerLazySingleton<ManagerFamilyBloc>(_ChosenBloc.new);
    chosen = '${Directory.systemTemp.createTempSync('family_picture').path}/chosen.png';
    File(chosen).writeAsBytesSync(base64Decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg=='));
  });
  tearDown(() async {
    TestDefaultBinaryMessengerBinding.instance.defaultBinaryMessenger.setMockMethodCallHandler(_picker, null);
    await walkTearDown();
  });

  Finder inToast(IconData icon) => find.descendant(of: find.byKey(const ValueKey('app_toast_card')), matching: find.byIcon(icon));
  _ChosenBloc bloc() => GetIt.instance<ManagerFamilyBloc>() as _ChosenBloc;

  Future<void> toastGoes(WidgetTester t) async {
    await t.pump(const Duration(seconds: 5));
    await settle(t);
  }

  /// Opens the new family form with [chosen] already picked, then taps the picture with the picker answering [answer].
  Future<void> pickAgain(WidgetTester t, Future<Object?> Function(MethodCall) answer) async {
    TestDefaultBinaryMessengerBinding.instance.defaultBinaryMessenger.setMockMethodCallHandler(_picker, answer);
    await pumpWalk(t, const ManagerFamilyPage());
    await settle(t);
    final picture = t.getCenter(find.descendant(of: find.byWidgetPredicate((w) => '${w.runtimeType}' == '_PickImageBody'), matching: find.byType(InkWell)));
    bloc().choose(chosen);
    await settle(t);
    await t.tapAt(picture);
    await settle(t);
  }

  testWidgets('a picture that cannot be opened is told as an error and the chosen one stays', (t) async {
    await pickAgain(t, (call) async => throw PlatformException(code: 'unknown_path', message: 'no access'));

    expect(inToast(Icons.error_rounded), findsOneWidget);
    expect(bloc().state.pathImage, chosen);
    await toastGoes(t);
  });

  testWidgets('cancelling the picker keeps the chosen picture', (t) async {
    await pickAgain(t, (call) async => null);

    expect(bloc().state.pathImage, chosen);
    expect(inToast(Icons.error_rounded), findsNothing);
  });

  testWidgets('creating a family with no picture is told as an error, not a success', (t) async {
    await pumpWalk(t, const ManagerFamilyPage());
    await settle(t);

    bloc().add(ManagerFamilyEvent(familyId: null, context: t.element(find.byType(ManagerFamilyPage))));
    await settle(t);

    expect(inToast(Icons.error_rounded), findsOneWidget);
    expect(inToast(Icons.check_circle_rounded), findsNothing);
    expect(sent.where((s) => s.call.startsWith('POST')), isEmpty);
    await toastGoes(t);
  });

  testWidgets('an edit the server refuses is told as an error, not a success', (t) async {
    answers['POST /families/edit/5'] = envelope(null, message: 'name taken', success: false);
    await pumpWalk(t, ManagerFamilyPage(data: ShowFamilyModel.fromJson(const {'id': 5, 'name': 'Desert Eagles', 'introduce': 'Chat every evening', 'image': ''})));
    await settle(t);

    bloc().add(ManagerFamilyEvent(familyId: '5', context: t.element(find.byType(ManagerFamilyPage))));
    await settle(t);
    await t.pump(const Duration(milliseconds: 300));

    expect(sent.map((s) => s.call).where((c) => c.startsWith('POST') && c.contains('families/edit/5')), hasLength(1));
    expect(inToast(Icons.error_rounded), findsOneWidget);
    expect(inToast(Icons.check_circle_rounded), findsNothing);
    await toastGoes(t);
  });
}
