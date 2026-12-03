import 'package:general/src/features/room/room_strings.dart';
import 'package:general/src/core/base/place_actions.dart';
import 'package:general/src/core/index.dart';
import 'package:flutter/widgets.dart';

import 'package:general/src/features/room/domain/entities/room_entity.dart';
import 'package:general/src/features/room/room_card_looks.dart';

import 'package:general/src/core/base/place_value.dart';
import 'package:general/src/core/base/places.dart';
import 'package:general/src/core/base/slots.dart';
import 'package:general/src/core/network/dio_factory.dart';
import 'package:general/src/features/room/data/rooms_list_remote_data_source.dart';
import 'package:general/src/features/room/data/rooms_list_repository_imp.dart';
import 'package:general/src/features/room/domain/rooms_list_repository.dart';
import 'package:general/src/features/room/domain/use_case/fetch_rooms_uc.dart';
import 'package:general/src/core/constants/string_manager.dart';
import 'package:general/src/features/room/presentation/home_rooms/bloc/home_bloc.dart';
import 'package:general/src/features/room/presentation/home_rooms/view/all_view_body.dart';
import 'package:general/src/features/room/presentation/home_rooms/view/me_view_body.dart';
import 'package:general/src/features/room/room_config.dart';
import 'package:general/src/features/room/room_stage_places.dart';
import 'package:get_it/get_it.dart';

/// The rooms on the home strip: "mine" (friends, follow, last created) and "popular". Opening the home starts the popular list; leaving it lets the list's scroll listener go.
/// The list the home page started when it opened, kept so leaving it lets go of the same one (the container may be reset by then).
HomeBloc? _shownBloc;

final roomsHomeTab = HomeTabEntry(
  id: 'rooms',
  order: 10,
  feature: roomFeatureSlug,
  available: () => RoomConfig.audioRoomsEnabled,
  subTabs: [
    HomeSubTab(
      id: 'me',
      titleKey: RoomStrings.me,
      body: (context, args) => MeViewBody(goToTab: args.goToTab),
    ),
    HomeSubTab(
      id: 'popular',
      titleKey: RoomStrings.popular,
      isDefault: true,
      body: (context, args) => AllViewBody(),
    ),
  ],
  onHomeShown: () {
    PlaceActions.fire('country.picker', {'op': 'load_categories'});
    final bloc = _shownBloc = GetIt.instance<HomeBloc>();
    if (!bloc.state.reqStatePopular.isLoaded) {
      bloc.add(const FetchPopularRoomsEvent(isPopularLoading: true));
    }
    bloc.add(const PopularAddListenerEvent());
  },
  onHomeLeft: () {
    _shownBloc?.add(const PopularRemoveListenerEvent());
    _shownBloc = null;
  },
);

/// The room card the base look draws in the home's lists (`home.card`: `base` is a `HomeCardBuilder`).
final PlaceEntry roomsHomeCard = PlaceEntry(
  id: 'rooms',
  feature: roomFeatureSlug,
  data: {
    'base': (Object item, int index, VoidCallback onTap) => RoomsCard(
          key: ValueKey(item),
          onTap: onTap,
          roomEntity: RoomEntity.ofItem(item),
          isShowSVGA: true,
          rank: index + 1,
        ),
  },
);

void registerRoomsHome(GetIt di) {
  di.registerLazySingleton<BaseRoomsListRemoteDataSource>(() => RoomsListRemoteDataSourceImp(di<DioFactory>()));
  di.registerLazySingleton<RoomsListRepository>(() => RoomsListRepositoryImp(di()));
  di.registerLazySingleton<FetchRoomsUC>(() => FetchRoomsUC(di()));
  Places.register('home.card', roomsHomeCard);
  di.registerLazySingleton<HomeBloc>(() => HomeBloc(di()));
  // The country strip/list asks for the rooms of a country (null = all) here.
  Places.register(
    'rooms.country_filter',
    PlaceEntry(id: 'room', feature: 'voice_rooms', data: {
      'call': (Map<String, Object?> args) async {
        di<HomeBloc>().add(FilterPopularRoomsEvent(
          isLoading: args['isLoading'] == true,
          isFirstPage: true,
          countryId: args['countryId'] as int?,
        ));
        return const <String, Object?>{'ok': true};
      },
    }),
  );
}
