// The invitees list shows what each invited user charged and the share the inviter got. The server keeps both in DECIMAL columns, and the
// database driver hands a DECIMAL to PHP as a string, so the JSON the app receives carries "user_charge":"100.00". `parseValue<int>` read
// such a string as 0: every invitee showed "coins charged 0" and "percentage 0".
//
// `_listBody` is what GET /user-earn-from-invitation answered in the server's own test run (MariaDB 10.4, the module's migrations, two rows
// planted for one inviter), not a body written to suit the parser. The amounts asserted here are whole; a rate with decimals ("2.50" is 2.5)
// and how the screens print it are in invitation_percent_test.dart.
//
// Mutation: read the two amounts with `parseValue<int>` again (the model before cc4628c18) and the three tests fail.

import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/features/invitation/data/data_source/invitation_remote_data_source.dart';
import 'package:general/src/features/invitation/data/model/invite_user_model.dart';

import 'invitation_fakes.dart';

const _listBody = <String, dynamic>{
  'success': true,
  'message': '',
  'data': [
    {
      'id': 82,
      'user_id': 121,
      'parent_id': 120,
      'updated_at': '2026-11-04T10:31:02.000000Z',
      'user_charge': '100.00',
      'parent_percentage': '10.00',
      'user': {'id': 121, 'name': 'Arden Farrell', 'uid': '121', 'profile': null},
    },
    {
      'id': 83,
      'user_id': 122,
      'parent_id': 120,
      'updated_at': '2026-11-03T09:30:00.000000Z',
      'user_charge': '48000.00',
      'parent_percentage': '0.00',
      'user': {'id': 122, 'name': 'Mona Adel', 'uid': '5520917', 'profile': null},
    },
  ],
  'paginates': null,
};

void main() {
  test('a decimal string of the server reads as the number it holds, not 0', () {
    final first = ((_listBody['data'] as List).first as Map<String, dynamic>);

    final model = InvitationUsersModel.fromMap(first);

    expect(model.userCharge, 100);
    expect(model.parentPercentage, 10);
    expect(model.name, 'Arden Farrell');
    expect(model.invitedId, '121');
  });

  test('the list the data source returns carries the amounts of every invitee', () async {
    final source = InvitationRemoteDataSourceImp(dioFactory: ScriptedServer({'GET /user-earn-from-invitation': [_listBody]}));

    final reply = await source.getInviteUserList();

    expect(reply.data!.map((u) => u.userCharge), [100, 48000]);
    expect(reply.data!.map((u) => u.parentPercentage), [10, 0]);
  });

  test('a number the server sends as a number, a missing amount and a word that is no number', () {
    InvitationUsersModel read(Object? charge, Object? percentage) =>
        InvitationUsersModel.fromMap({'user_charge': charge, 'parent_percentage': percentage, 'user': const {'uid': '1', 'name': 'x'}});

    expect(read(250, 10).userCharge, 250);
    expect(read(250.0, 10.0).parentPercentage, 10);
    expect(read(null, null).userCharge, 0, reason: 'a row with no amount yet');
    expect(read('', 'n/a').parentPercentage, 0, reason: 'nothing to read stays 0, it does not throw');
  });
}
