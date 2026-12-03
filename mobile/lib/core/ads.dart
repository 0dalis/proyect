import 'dart:async';

import 'package:flutter/material.dart';
import 'package:google_mobile_ads/google_mobile_ads.dart';
import 'package:lucide_icons_flutter/lucide_icons.dart';

import '../features/auth/session_controller.dart';

/// Publicidad (Google AdMob) para empleados de empresas en plan Free.
///
/// Quién ve anuncios lo decide el backend (`show_ads` en GET me): plan Free,
/// sin ser dueño ni RH y sin días ganados con el anuncio recompensado.
///
/// Los IDs se cambian al compilar (`--dart-define=ADMOB_BANNER_ID=...`). Por
/// defecto son los de PRUEBA de Google: usar IDs reales en desarrollo puede
/// hacer que Google suspenda la cuenta de AdMob.
class AdsService {
  AdsService._();

  static final instance = AdsService._();

  static const _bannerId = String.fromEnvironment(
    'ADMOB_BANNER_ID',
    defaultValue: 'ca-app-pub-3940256099942544/9214589741',
  );
  static const _interstitialId = String.fromEnvironment(
    'ADMOB_INTERSTITIAL_ID',
    defaultValue: 'ca-app-pub-3940256099942544/1033173712',
  );
  static const _rewardedId = String.fromEnvironment(
    'ADMOB_REWARDED_ID',
    defaultValue: 'ca-app-pub-3940256099942544/5224354917',
  );

  bool _started = false;
  InterstitialAd? _interstitial;
  RewardedAd? _rewarded;

  /// Se llama al saber que el usuario ve anuncios: arranca el SDK y deja listos
  /// el intersticial y el recompensado para que salgan al instante.
  Future<void> prepare() async {
    if (!_started) {
      _started = true;
      await MobileAds.instance.initialize();
    }
    _loadInterstitial();
    _loadRewarded();
  }

  void _loadInterstitial() {
    if (_interstitial != null) return;
    InterstitialAd.load(
      adUnitId: _interstitialId,
      request: const AdRequest(),
      adLoadCallback: InterstitialAdLoadCallback(
        onAdLoaded: (ad) => _interstitial = ad,
        onAdFailedToLoad: (e) =>
            debugPrint('[ads] intersticial no cargó: ${e.message}'),
      ),
    );
  }

  void _loadRewarded() {
    if (_rewarded != null) return;
    RewardedAd.load(
      adUnitId: _rewardedId,
      request: const AdRequest(),
      rewardedAdLoadCallback: RewardedAdLoadCallback(
        onAdLoaded: (ad) => _rewarded = ad,
        onAdFailedToLoad: (e) =>
            debugPrint('[ads] recompensado no cargó: ${e.message}'),
      ),
    );
  }

  /// Pantalla completa después de checar. Si no hay anuncio listo (sin red,
  /// sin inventario) no pasa nada: la checada ya está registrada.
  Future<void> showInterstitial() async {
    final ad = _interstitial;
    if (ad == null) {
      _loadInterstitial();
      return;
    }
    _interstitial = null;
    final closed = Completer<void>();
    ad.fullScreenContentCallback = FullScreenContentCallback(
      onAdDismissedFullScreenContent: (ad) {
        ad.dispose();
        closed.complete();
        _loadInterstitial();
      },
      onAdFailedToShowFullScreenContent: (ad, _) {
        ad.dispose();
        closed.complete();
        _loadInterstitial();
      },
    );
    await ad.show();
    await closed.future;
  }

  bool get rewardedReady => _rewarded != null;

  /// Video recompensado: true solo si Google confirmó que se vio completo.
  /// Entonces el backend da los días sin anuncios (POST me/ad-free).
  Future<bool> showRewarded(SessionController session) async {
    final ad = _rewarded;
    if (ad == null) {
      _loadRewarded();
      return false;
    }
    _rewarded = null;
    var earned = false;
    final closed = Completer<void>();
    ad.fullScreenContentCallback = FullScreenContentCallback(
      onAdDismissedFullScreenContent: (ad) {
        ad.dispose();
        closed.complete();
        _loadRewarded();
      },
      onAdFailedToShowFullScreenContent: (ad, _) {
        ad.dispose();
        closed.complete();
        _loadRewarded();
      },
    );
    await ad.show(onUserEarnedReward: (_, _) => earned = true);
    await closed.future;
    if (!earned) return false;

    await session.api.post('me/ad-free');
    await session.refreshUser();
    return true;
  }
}

/// Banner adaptable anclado (ancho del celular, ~50-60 px de alto). Si no
/// carga, no deja hueco.
class AdBanner extends StatefulWidget {
  const AdBanner({super.key});

  @override
  State<AdBanner> createState() => _AdBannerState();
}

class _AdBannerState extends State<AdBanner> {
  BannerAd? _ad;
  bool _loaded = false;

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    if (_ad == null) _load();
  }

  Future<void> _load() async {
    final width = MediaQuery.sizeOf(context).width.truncate();
    final size = await AdSize.getLargeAnchoredAdaptiveBannerAdSize(width);
    if (size == null || !mounted) return;
    final ad = BannerAd(
      adUnitId: AdsService._bannerId,
      size: size,
      request: const AdRequest(),
      listener: BannerAdListener(
        onAdLoaded: (_) {
          if (mounted) setState(() => _loaded = true);
        },
        onAdFailedToLoad: (ad, e) {
          debugPrint('[ads] banner no cargó: ${e.message}');
          ad.dispose();
        },
      ),
    );
    _ad = ad;
    await ad.load();
  }

  @override
  void dispose() {
    _ad?.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final ad = _ad;
    if (!_loaded || ad == null) return const SizedBox.shrink();
    return SizedBox(
      width: ad.size.width.toDouble(),
      height: ad.size.height.toDouble(),
      child: AdWidget(ad: ad),
    );
  }
}

/// Franja de anuncios del inicio: el banner, "Tu empresa usa el plan gratuito"
/// y la oferta de quitar los anuncios 2 días viendo un video.
class AdStrip extends StatelessWidget {
  const AdStrip({super.key, required this.session});

  final SessionController session;

  @override
  Widget build(BuildContext context) {
    final outline = Theme.of(context).colorScheme.outline;
    return ColoredBox(
      color: Theme.of(context).colorScheme.surfaceContainerLowest,
      child: Column(
        mainAxisSize: MainAxisSize.min,
        children: [
          const AdBanner(),
          Padding(
            padding: const EdgeInsets.fromLTRB(16, 2, 8, 2),
            child: Row(
              children: [
                Expanded(
                  child: Text(
                    'Tu empresa usa el plan gratuito de AsistControl',
                    style: TextStyle(fontSize: 11, color: outline),
                  ),
                ),
                RewardedOfferButton(session: session, compact: true),
              ],
            ),
          ),
        ],
      ),
    );
  }
}

/// "Quitar anuncios 2 días": abre el video recompensado. Opcional: el usuario decide.
class RewardedOfferButton extends StatefulWidget {
  const RewardedOfferButton({
    super.key,
    required this.session,
    this.compact = false,
  });

  final SessionController session;
  final bool compact;

  @override
  State<RewardedOfferButton> createState() => _RewardedOfferButtonState();
}

class _RewardedOfferButtonState extends State<RewardedOfferButton> {
  bool _busy = false;

  Future<void> _watch() async {
    if (!AdsService.instance.rewardedReady) {
      ScaffoldMessenger.of(context).showSnackBar(
        const SnackBar(
          content: Text('El video aún no está listo. Intenta en un momento.'),
        ),
      );
      AdsService.instance.prepare();
      return;
    }
    setState(() => _busy = true);
    try {
      final earned = await AdsService.instance.showRewarded(widget.session);
      if (!mounted) return;
      ScaffoldMessenger.of(context).showSnackBar(
        SnackBar(
          content: Text(
            earned
                ? '¡Listo! No verás anuncios por 2 días.'
                : 'Para quitar los anuncios hay que ver el video completo.',
          ),
        ),
      );
    } catch (_) {
      if (mounted) {
        ScaffoldMessenger.of(context).showSnackBar(
          const SnackBar(
            content: Text(
              'No se pudo aplicar la recompensa. Intenta de nuevo.',
            ),
          ),
        );
      }
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  @override
  Widget build(BuildContext context) => widget.compact
      ? TextButton.icon(
          onPressed: _busy ? null : _watch,
          style: TextButton.styleFrom(
            visualDensity: VisualDensity.compact,
            textStyle: const TextStyle(fontSize: 12),
          ),
          icon: const Icon(LucideIcons.circlePlay, size: 16),
          label: const Text('Quitar anuncios 2 días'),
        )
      : TextButton(
          onPressed: _busy ? null : _watch,
          child: const Text(
            '¿Sin anuncios? Mira un video y olvídate de ellos por 2 días',
            textAlign: TextAlign.center,
          ),
        );
}
