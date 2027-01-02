import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/base/places.dart';
import 'package:general/src/core/base/typed_text_check.dart';
import 'package:general/src/core/index.dart' show AppToast;
import 'package:general/src/features/family/data/model/show_family_model.dart';
import 'package:general/src/features/family/presentation/manger_family/bloc/manager_family_bloc.dart';
import 'package:general/src/features/family/presentation/manger_family/view/manger_family_page.dart';
import 'package:get_it/get_it.dart';

import 'family_walk_harness.dart';

const _viewed = {'id': 5, 'name': 'Desert Eagles', 'introduce': 'Chat every evening', 'image': ''};

/// No forbidden word in the families. A name or an introduction holding one is not sent and the person is told why; a clean
/// one is sent; and without the word filter installed the same text is sent (the families only ask, they do not carry the list).
void main() {
  setUp(() {
    walkSetUp();
    AppToast.resetForTest();
  });
  tearDown(walkTearDown);

  void installFilter(List<String> asked) {
    Places.register(TypedTextCheck.place, PlaceEntry(id: 'word_filter', data: {
      'allowsIn': (String text, {String field = 'text'}) {
        asked.add(field);
        if (!text.contains('damn')) return true;
        AppToast.error(walkNav.currentContext, 'not allowed: damn');
        return false;
      },
    }));
  }

  Future<void> save(WidgetTester t, {required String name, required String bio}) async {
    await pumpWalk(t, ManagerFamilyPage(data: ShowFamilyModel.fromJson(_viewed)));
    await settle(t);
    final bloc = GetIt.instance<ManagerFamilyBloc>();
    bloc.state.name.text = name;
    bloc.state.bio.text = bio;
    bloc.add(ManagerFamilyEvent(familyId: '5', context: t.element(find.byType(ManagerFamilyPage))));
    await settle(t);
    await t.pump(const Duration(milliseconds: 300));
  }

  Iterable<String> edits() => sent.map((s) => s.call).where((c) => c.startsWith('POST') && c.contains('families/edit/5'));

  testWidgets('an edited family whose name holds a forbidden word is not sent and tells why', (t) async {
    installFilter([]);
    await save(t, name: 'a damn name', bio: 'Chat every evening');
    expect(edits(), isEmpty);
    expect(find.text('not allowed: damn'), findsOneWidget);
  });

  testWidgets('an edited family whose introduction holds a forbidden word is not sent and tells why', (t) async {
    installFilter([]);
    await save(t, name: 'Desert Eagles', bio: 'a damn introduction');
    expect(edits(), isEmpty);
    expect(find.text('not allowed: damn'), findsOneWidget);
  });

  testWidgets('an edited family with clean words is sent', (t) async {
    final asked = <String>[];
    installFilter(asked);
    await save(t, name: 'Desert Eagles', bio: 'Chat every evening');
    expect(edits(), hasLength(1));
    expect(asked, ['family_name', 'family_bio']);
  });

  testWidgets('without the word filter the same words are sent', (t) async {
    await save(t, name: 'a damn name', bio: 'a damn introduction');
    expect(edits(), hasLength(1));
  });

  testWidgets('a new family asks the filter for its name and its introduction before anything else', (t) async {
    final asked = <String>[];
    installFilter(asked);
    await pumpWalk(t, const ManagerFamilyPage());
    await settle(t);
    final bloc = GetIt.instance<ManagerFamilyBloc>();
    bloc.state.name.text = 'a damn name';
    bloc.state.bio.text = 'Chat every evening';
    bloc.add(ManagerFamilyEvent(familyId: null, context: t.element(find.byType(ManagerFamilyPage))));
    await settle(t);
    expect(asked, ['family_name']);
    expect(sent.where((s) => s.call.startsWith('POST')), isEmpty);
    expect(find.text('not allowed: damn'), findsOneWidget);
  });
}
