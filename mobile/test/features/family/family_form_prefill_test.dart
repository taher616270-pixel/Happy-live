import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/features/family/presentation/family_screen/view/family_screen.dart';
import 'package:general/src/features/family/data/model/show_family_model.dart';
import 'package:general/src/features/family/presentation/family_screen/bloc/show_family/show_family_bloc.dart';
import 'package:general/src/features/family/presentation/manger_family/bloc/manager_family_bloc.dart';
import 'package:general/src/features/family/presentation/manger_family/view/manger_family_page.dart';
import 'package:get_it/get_it.dart';

import 'family_walk_harness.dart';

const _viewed = {'id': 5, 'name': 'Desert Eagles', 'introduce': 'Chat every evening', 'image': ''};

void main() {
  setUp(() => walkSetUp());
  tearDown(walkTearDown);

  List<String> fields() {
    final state = GetIt.instance<ManagerFamilyBloc>().state;
    return [state.name.text, state.bio.text];
  }

  testWidgets('creating a family opens an empty form even after another family was viewed', (t) async {
    answers['GET /families/show/5'] = _viewed;
    await pumpWalk(t, const FamilyScreen(familyId: '5'));
    await settle(t);
    expect(GetIt.instance<ShowFamilyBloc>().state.showFamilyEntity?.name, 'Desert Eagles');
    walkNav.currentState!.pushReplacement(MaterialPageRoute<void>(builder: (_) => const ManagerFamilyPage()));
    await settle(t);
    expect(fields(), ['', '']);
  });

  testWidgets('editing a family opens the form filled with that family', (t) async {
    await pumpWalk(t, ManagerFamilyPage(data: ShowFamilyModel.fromJson(_viewed)));
    await settle(t);
    expect(fields(), ['Desert Eagles', 'Chat every evening']);
  });

  testWidgets('a new family form opens with no picked picture', (t) async {
    await pumpWalk(t, const ManagerFamilyPage());
    await settle(t);
    expect(GetIt.instance<ManagerFamilyBloc>().state.pathImage, '');
  });

  testWidgets('editing a family that has an image opens with no picked picture', (t) async {
    await pumpWalk(t, ManagerFamilyPage(data: ShowFamilyModel.fromJson(const {'id': 5, 'name': 'Desert Eagles', 'introduce': 'Chat every evening', 'image': 'families/eagles.png'})));
    await settle(t);
    expect(GetIt.instance<ManagerFamilyBloc>().state.pathImage, '');
  });
}
