import {
  AfterViewInit,
  Component,
  ElementRef,
  EventEmitter,
  Input,
  OnChanges,
  OnDestroy,
  Output,
  ViewChild,
} from '@angular/core';
import * as L from 'leaflet';

const DEFAULT_CENTER: L.LatLngTuple = [19.4326, -99.1332]; // CDMX

/**
 * Pin de Bootstrap Icons en lugar de los PNG de Leaflet (su ruta se rompía al
 * empaquetar). Estilos en línea: el HTML del divIcon queda fuera del componente.
 * La punta del pin (abajo al centro) marca la coordenada.
 */
const PIN = L.divIcon({
  className: '',
  html: '<i class="bi bi-geo-alt-fill" style="display:block;font-size:32px;line-height:1;color:#3b82f6;filter:drop-shadow(0 1px 2px rgb(0 0 0 / .4))"></i>',
  iconSize: [32, 32],
  iconAnchor: [16, 32],
});

export interface MapMarker {
  latitude: number;
  longitude: number;
  label: string;
}

/**
 * Uso:
 *   <app-geofence-map class="h-72"
 *     [latitude]="form.value.latitude" [longitude]="form.value.longitude" [radius]="form.value.geofence_radius"
 *     [editable]="true" (locationChange)="setLocation($event)">
 *   </app-geofence-map>
 *
 * Inputs: latitude (null), longitude (null), radius (50, metros), editable (false),
 *         marker: MapMarker | null (punto extra, p. ej. dónde checó un empleado).
 * Outputs: locationChange: { latitude, longitude } → al hacer clic o arrastrar el marcador (si editable).
 * El alto lo da quien lo usa (mínimo 180 px).
 */
@Component({
  selector: 'app-geofence-map',
  standalone: true,
  templateUrl: './geofence-map.component.html',
  styleUrl: './geofence-map.component.css',
})
export class GeofenceMapComponent implements AfterViewInit, OnChanges, OnDestroy {
  @Input() latitude: number | null = null;
  @Input() longitude: number | null = null;
  @Input() radius = 50;
  @Input() editable = false;
  @Input() marker: MapMarker | null = null;
  @Output() locationChange = new EventEmitter<{ latitude: number; longitude: number }>();

  @ViewChild('map') container!: ElementRef<HTMLDivElement>;

  private map?: L.Map;
  private officeMarker?: L.Marker;
  private circle?: L.Circle;
  private extraMarker?: L.CircleMarker;

  ngAfterViewInit(): void {
    this.map = L.map(this.container.nativeElement).setView(DEFAULT_CENTER, 12);
    L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
      maxZoom: 19,
      attribution: '&copy; OpenStreetMap',
    }).addTo(this.map);

    if (this.editable) {
      this.map.on('click', (event: L.LeafletMouseEvent) => this.emit(event.latlng));
    }
    this.render(true);
    // El mapa suele crearse dentro de un modal; recalcula su tamaño cuando ya es visible
    setTimeout(() => this.map?.invalidateSize(), 50);
  }

  ngOnChanges(): void {
    this.render();
  }

  ngOnDestroy(): void {
    this.map?.remove();
  }

  private emit(latlng: L.LatLng): void {
    this.locationChange.emit({
      latitude: Number(latlng.lat.toFixed(7)),
      longitude: Number(latlng.lng.toFixed(7)),
    });
  }

  private render(recenter = false): void {
    if (!this.map) {
      return;
    }
    if (this.latitude !== null && this.longitude !== null) {
      const point: L.LatLngTuple = [this.latitude, this.longitude];
      if (!this.officeMarker) {
        this.officeMarker = L.marker(point, { icon: PIN, draggable: this.editable }).addTo(
          this.map,
        );
        this.officeMarker.on('dragend', () => this.emit(this.officeMarker!.getLatLng()));
        // Leaflet necesita el hex: --color-blue-500 (src/styles.css)
        this.circle = L.circle(point, {
          radius: this.radius,
          color: '#3b82f6',
          fillOpacity: 0.15,
        }).addTo(this.map);
        recenter = true;
      } else {
        this.officeMarker.setLatLng(point);
        this.circle!.setLatLng(point).setRadius(this.radius);
      }
    }

    this.extraMarker?.remove();
    if (this.marker) {
      this.extraMarker = L.circleMarker([this.marker.latitude, this.marker.longitude], {
        radius: 7,
        color: '#ef4444', // --color-red-500
        fillOpacity: 0.9,
      })
        .bindTooltip(this.marker.label, { permanent: true, direction: 'top' })
        .addTo(this.map);
    }

    if (recenter && this.circle) {
      const bounds = this.circle.getBounds();
      this.map.fitBounds(this.extraMarker ? bounds.extend(this.extraMarker.getLatLng()) : bounds, {
        maxZoom: 18,
        padding: [30, 30],
      });
    }
  }
}
