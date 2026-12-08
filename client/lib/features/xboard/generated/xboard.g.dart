// GENERATED CODE - DO NOT MODIFY BY HAND
// Hand-written to mirror riverpod_generator output until
// `dart run build_runner build` regenerates it; see BUILD_NOTES.md.

part of '../state.dart';

// **************************************************************************
// RiverpodGenerator
// **************************************************************************

// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, type=warning

@ProviderFor(Xboard)
final xboardProvider = XboardProvider._();

final class XboardProvider extends $NotifierProvider<Xboard, XboardState> {
  XboardProvider._()
    : super(
        from: null,
        argument: null,
        retry: null,
        name: r'xboardProvider',
        isAutoDispose: false,
        dependencies: null,
        $allTransitiveDependencies: null,
      );

  @override
  String debugGetCreateSourceHash() => _$xboardHash();

  @$internal
  @override
  Xboard create() => Xboard();

  /// {@macro riverpod.override_with_value}
  Override overrideWithValue(XboardState value) {
    return $ProviderOverride(
      origin: this,
      providerOverride: $SyncValueProvider<XboardState>(value),
    );
  }
}

String _$xboardHash() => r'6c4083fd47d42a40575b890ca4cdb2c9d9b8c014';

abstract class _$Xboard extends $Notifier<XboardState> {
  XboardState build();
  @$mustCallSuper
  @override
  WhenComplete runBuild() {
    final ref = this.ref as $Ref<XboardState, XboardState>;
    final element =
        ref.element
            as $ClassProviderElement<
              AnyNotifier<XboardState, XboardState>,
              XboardState,
              Object?,
              Object?
            >;
    return element.handleCreate(ref, build);
  }
}
