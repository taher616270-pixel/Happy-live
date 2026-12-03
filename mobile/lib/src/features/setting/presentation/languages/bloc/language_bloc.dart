import 'package:general/src/core/index.dart';

part 'language_event.dart';
part 'language_state.dart';

class LanguageBloc extends Bloc<LanguageEvent, LanguageState> {
  LanguageBloc() : super(const LanguageInitial()) {
    on<LanguageEvent>((event, emit) async {
      if (event is ChangeLanguageEvent) {
        // Persistence belongs to AppLanguage.change — the single writer. This
        // bloc only broadcasts the change so listening widgets rebuild.
        emit(const LanguageLoading());
        emit(LanguageChanged(event.languageCode));
      }
    });

    add(ChangeLanguageEvent(AppLanguage.code));
  }
}
