import { Component, computed, signal } from '@angular/core';
import { RouterLink } from '@angular/router';
import { PRODUCTS } from '../../products';

@Component({
  selector: 'app-productos',
  imports: [RouterLink],
  templateUrl: './productos.html',
})
export class Productos {
  protected readonly categories = ['Todos', ...new Set(PRODUCTS.map(p => p.category))];
  protected readonly cat = signal('Todos');
  protected readonly list = computed(() => PRODUCTS.filter(p => this.cat() === 'Todos' || p.category === this.cat()));
}
