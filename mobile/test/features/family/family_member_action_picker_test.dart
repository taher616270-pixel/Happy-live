// The long-press menu of a family member: the owner picks a role (the right call goes out) or removes the member (a question first,
// and nothing is sent unless the answer is yes). Cancelling or closing the sheet sends nothing.

import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/index.dart' show AppListRow;
import 'package:general/src/features/family/presentation/family_member/view/widgets/family_member_action_picker.dart';
import 'package:general/src/features/family/presentation/family_screen/bloc/show_family/show_family_bloc.dart';
import 'package:get_it/get_it.dart';

import 'family_walk_harness.dart';

const _family = {
  'id': 5,
  'name': 'Desert Eagles',
  'introduce': 'Chat every evening',
  'image': '',
  'max_num_of_members': 50,
  'num_of_members': 2,
  'am_i_admin': true,
  'am_i_owner': true,
  'am_i_member': true,
  'requested': false,
  'num_of_requests': 0,
};

class _Host extends StatelessWidget {
  const _Host({required this.status});
  final int status;

  @override
  Widget build(BuildContext context) => Scaffold(
        body: Center(
          child: TextButton(
            onPressed: () => showFamilyMemberActionPicker(
              context: context,
              amITheOwner: true,
              amIAnAdmin: true,
              familyStatus: status,
              userId: '9',
              familyId: '5',
            ),
            child: const Text('open picker'),
          ),
        ),
      );
}

Future<void> _open(WidgetTester t, {required int status}) async {
  walkSetUp(familyId: 5);
  answers['GET /families/show/5'] = _family;
  // the call is what is checked: a refusal keeps the member list untouched (the success path edits a list this test did not load)
  answers['POST /families/change_user_type'] = envelope(null, message: 'no', success: false);
  answers['POST /families/remove_user'] = <String, Object?>{};
  await pumpWalk(t, _Host(status: status));
  GetIt.instance<ShowFamilyBloc>().add(const ShowFamilyEvent(familyId: '5'));
  await settle(t);
  await t.tap(find.text('open picker'));
  await settle(t);
}

List<({String call, Object? body})> _calls(String path) => sent.where((c) => c.call.endsWith(path)).toList();

List<String> _uris(String path) => sentUris.where((u) => u.contains(path)).toList();

void main() {
  tearDown(walkTearDown);

  testWidgets('picking Add Admin sends the role 1 for that user', (t) async {
    await _open(t, status: 0);
    expect(find.text('Add Admin'), findsOneWidget);
    await t.tap(find.text('Add Admin'));
    await settle(t);
    expect(_calls('/change_user_type'), hasLength(1));
    expect(_calls('/change_user_type').single.call, startsWith('POST'));
    expect(_uris('/change_user_type').single, allOf(contains('user_id=9'), contains('family_id=5'), contains('type=1')));
  });

  testWidgets('Remove Admin is offered to an admin and sends the role 0', (t) async {
    await _open(t, status: 1);
    expect(find.text('Add Admin'), findsNothing);
    await t.tap(find.text('Remove Admin'));
    await settle(t);
    expect(_calls('/change_user_type'), hasLength(1));
    expect(_uris('/change_user_type').single, allOf(contains('user_id=9'), contains('type=0')));
  });

  testWidgets('closing the sheet without a choice sends nothing', (t) async {
    await _open(t, status: 0);
    await t.tapAt(const Offset(10, 10));
    await settle(t);
    expect(_calls('/change_user_type'), isEmpty);
    expect(_calls('/remove_user'), isEmpty);
  });

  testWidgets('only the Delete Member row is a danger row', (t) async {
    await _open(t, status: 0);
    final rows = t.widgetList<AppListRow>(find.byType(AppListRow)).toList();
    expect(rows.singleWhere((r) => r.title == 'Delete Member').danger, isTrue);
    expect(rows.singleWhere((r) => r.title == 'Add Admin').danger, isFalse);
  });

  testWidgets('Delete Member asks first and sends nothing before the answer', (t) async {
    await _open(t, status: 0);
    await t.tap(find.text('Delete Member'));
    await settle(t);
    expect(find.text('Are you sure you want to remove this member?'), findsOneWidget);
    expect(_calls('/remove_user'), isEmpty, reason: 'the question is on screen and no call went out');
  });

  testWidgets('answering Cancel to the question removes nobody', (t) async {
    await _open(t, status: 0);
    await t.tap(find.text('Delete Member'));
    await settle(t);
    await t.tap(find.text('Cancel'));
    await settle(t);
    expect(find.text('Are you sure you want to remove this member?'), findsNothing);
    expect(_calls('/remove_user'), isEmpty);
  });

  testWidgets('answering Confirm removes that member of that family', (t) async {
    await _open(t, status: 0);
    await t.tap(find.text('Delete Member'));
    await settle(t);
    await t.tap(find.text('Confirm'));
    await settle(t);
    expect(_calls('/remove_user'), hasLength(1));
    expect(_uris('/remove_user').single, allOf(contains('user_id=9'), contains('family_id=5')));
  });
}
