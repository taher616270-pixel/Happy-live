part of '../edit_profile_screen.dart';

class PickImageBody extends StatelessWidget {
  const PickImageBody({
    super.key,
    required this.bloc,
    this.image,
    this.name = '',
  });

  final EditInformationBloc bloc;
  final String? image;
  final String name;

  @override
  Widget build(BuildContext context) {
    return BlocBuilder<EditInformationBloc, EditInformationState>(
      bloc: di<EditInformationBloc>(),
      buildWhen: (prev, curr) => prev.image != curr.image,
      builder: (context, state) {
        final picked = state.image;
        if (picked != null) {
          return kIsWeb
              ? Image.network(picked.path, fit: BoxFit.cover)
              : Image.file(File(picked.path), fit: BoxFit.cover);
        }
        return UserImage(
          imageSize: 96.w,
          borderRadius: BorderRadius.circular(AppRadius.full),
          boxFit: BoxFit.cover,
          displayName: name,
          image: image ?? '',
        );
      },
    );
  }
}
