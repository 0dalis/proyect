import 'dart:math' as math;

import 'package:flutter/material.dart';

/// Símbolo de AsistControl: una "C" con la palomita de "registrado".
/// Misma geometría que frontend/public/brand/asistcontrol-symbol.svg (lienzo de 512).
class BrandMark extends StatelessWidget {
  const BrandMark({super.key, this.size = 48, this.color = Colors.white});

  final double size;
  final Color color;

  @override
  Widget build(BuildContext context) => Semantics(
    label: 'AsistControl',
    image: true,
    child: CustomPaint(
      size: Size.square(size),
      painter: _BrandMarkPainter(color),
    ),
  );
}

class _BrandMarkPainter extends CustomPainter {
  _BrandMarkPainter(this.color);

  final Color color;

  @override
  void paint(Canvas canvas, Size size) {
    canvas.scale(size.width / 512);
    final stroke = Paint()
      ..color = color
      ..style = PaintingStyle.stroke
      ..strokeCap = StrokeCap.round
      ..strokeJoin = StrokeJoin.round;

    // La "C": de 37° (punta inferior) a -54° (punta superior), pasando por la izquierda
    canvas.drawArc(
      Rect.fromCircle(center: const Offset(250, 256), radius: 177),
      37 * math.pi / 180,
      269 * math.pi / 180,
      false,
      stroke..strokeWidth = 72,
    );
    canvas.drawPath(
      Path()
        ..moveTo(197, 251)
        ..lineTo(257, 316)
        ..lineTo(446, 159),
      stroke..strokeWidth = 58,
    );
  }

  @override
  bool shouldRepaint(_BrandMarkPainter old) => old.color != color;
}
