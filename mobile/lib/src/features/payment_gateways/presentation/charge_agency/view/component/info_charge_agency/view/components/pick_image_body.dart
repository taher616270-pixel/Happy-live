part of 'package:general/src/features/payment_gateways/presentation/charge_agency/view/component/info_charge_agency/view/info_charge_agency_screen.dart';

/// The agency's picture: a square 88 image with rounded corners and a "Change photo" chip under it that opens the gallery.
class _PickImageBody extends StatelessWidget {
  const _PickImageBody({
    required this.bloc,
    required this.state,
  });

  final UpdateChargeAgencyBloc bloc;
  final GetChargeAgencyStates state;

  @override
  Widget build(BuildContext context) {
    final agency = state.myChargeAgencyData;
    final size = 88.w;
    return Column(
      mainAxisSize: MainAxisSize.min,
      children: [
        BlocBuilder<UpdateChargeAgencyBloc, UpdateChargeAgencyState>(
          bloc: bloc,
          buildWhen: (prev, curr) => prev.pathImg != curr.pathImg,
          builder: (context, chargeState) {
            return chargeState.pathImg.isNotEmpty
                ? ClipRRect(
                    borderRadius: BorderRadius.circular(size * AppRadius.entityRatio),
                    child: Image.file(File(chargeState.pathImg), height: size, width: size, fit: BoxFit.cover),
                  )
                : EntityImage(
                    image: agency?.img ?? '',
                    name: agency?.name ?? '',
                    size: size,
                    border: Border.all(color: AppRole.border),
                  );
          },
        ),
        AppSpace.md.hBox,
        GestureDetector(
          onTap: () => bloc.add(PickImageEvent(source: ImageSource.gallery, phone: agency?.phone ?? '', id: '${agency?.id ?? ''}')),
          child: const AppChip(label: ChargeAgencyStrings.changePhoto, translate: true, icon: Icons.camera_alt_outlined),
        ),
      ],
    );
  }
}
