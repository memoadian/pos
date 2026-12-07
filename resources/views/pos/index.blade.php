@extends('layouts.app')
@section('title', 'Punto de Venta')
@section('content')
<div id="posSurface" data-pos-context='@json(["user_id" => auth()->id(), "branch_id" => $branch->id, "cash_register_id" => $cashRegister->id])' class="flex flex-col print:hidden lg:h-[calc(100vh-120px)]">
    {{-- Header del POS --}}
    <h1 class="sr-only">Punto de venta</h1>
    <div class="bg-white border-b border-slate-200 px-4 py-2 flex flex-wrap justify-between items-center gap-x-4 gap-y-1 flex-shrink-0">
        <div class="flex min-w-0 items-center gap-3">
            <div class="flex min-w-0 items-center gap-2">
                <i class="bi bi-shop text-cyan-600"></i>
                <span class="break-words min-w-0 font-medium text-slate-900">{{ $branch->name }}</span>
            </div>
            <div class="flex shrink-0 items-center gap-2 text-sm text-slate-600">
                <i class="bi bi-cash-stack"></i>
                <span>Caja #{{ $cashRegister->id }}</span>
            </div>
        </div>
        <div class="flex flex-wrap items-center gap-x-3 gap-y-1">
            {{-- Estado de conexion + ventas por sincronizar. Lo controla
                 resources/js/pos/{connection,sync}.js via window.PosOffline. --}}
            <span id="connectionBadge" class="hidden items-center gap-1.5 text-xs font-medium px-2.5 py-1 rounded-full">
                <i class="bi"></i>
                <span></span>
            </span>
            <button type="button" id="pendingSyncBadge"
                    class="hidden items-center gap-1.5 text-xs font-medium px-2.5 py-1 rounded-full bg-amber-100 text-amber-700 hover:bg-amber-200 transition-colors"
                    title="Ventas cobradas sin internet, pendientes de enviar al servidor">
                <i class="bi bi-cloud-arrow-up"></i>
                <span id="pendingSyncCount">0</span>
            </button>
            <a href="{{ route('cash-register.close') }}"
               id="closeCashRegisterLink"
               class="min-h-11 text-sm text-red-600 hover:text-red-700 flex items-center gap-1">
                <i class="bi bi-x-circle"></i>
                <span>Cerrar Caja</span>
            </a>
        </div>
    </div>

    <p id="backgroundSyncNotice" class="hidden px-4 py-2 text-sm bg-amber-50 text-amber-900" role="status">
        Este navegador no permite sincronizar en segundo plano. Mantén el POS abierto hasta enviar todas las ventas pendientes.
    </p>

    {{-- Contenido Principal: 2 columnas (apiladas en pantallas angostas).
         En mobile no se fuerza la altura: la pagina crece con el contenido y
         el scroll lo maneja el contenedor del layout, para que "Orden Actual"
         siempre sea alcanzable. En desktop (lg+) se mantiene el panel fijo de
         2 columnas con scroll interno en cada una. --}}
    <div class="flex flex-col lg:flex-1 lg:flex-row lg:overflow-hidden">
        {{-- Columna Izquierda: Buscador --}}
        <div class="w-full lg:w-1/2 lg:flex-1 lg:border-r border-b lg:border-b-0 border-slate-200 flex flex-col bg-white lg:min-h-0">
            {{-- Buscador --}}
            <div class="p-4 border-b border-slate-200">
                <div class="relative">
                    <label for="searchInput" class="sr-only">Buscar producto por nombre o código</label>
                    <span class="absolute inset-y-0 left-0 pl-3 flex items-center text-slate-400">
                        <i class="bi bi-search"></i>
                    </span>
                    <input type="text"
                           id="searchInput"
                           placeholder="Nombre o código de producto"
                           class="w-full pl-10 pr-4 py-3 border border-slate-300 rounded-lg focus:ring-2 focus:ring-cyan-500 focus:border-cyan-500 outline-none transition"
                           autocomplete="off">
                </div>
                <label class="flex items-center gap-2 mt-2 text-sm text-slate-600 cursor-pointer" title="Muestra si hay stock en otras sucursales. Solo puedes vender el stock de tu sucursal actual.">
                    <input type="checkbox" id="allBranches" class="rounded border-slate-300 text-cyan-600 focus:ring-cyan-500">
                    <span>Buscar en todas las sucursales</span>
                </label>
            </div>

            {{-- Resultados --}}
            <div class="p-4 max-h-[38dvh] overflow-auto lg:max-h-none lg:flex-1" id="searchResults" role="region" aria-live="polite" aria-label="Resultados de búsqueda">
                <div class="text-center text-slate-500 py-4 lg:py-8">
                    <i class="bi bi-search text-4xl text-slate-300 mb-3 block"></i>
                    <p>Escribe para buscar productos...</p>
                    <p class="text-xs mt-1">o escanea un codigo de barras</p>
                </div>
            </div>
        </div>

        <button type="button" id="mobileOrderLink" class="hidden sticky top-0 z-20 w-full min-h-11 items-center justify-between gap-2 bg-white px-4 py-2 border-b border-slate-200 text-sm font-medium text-cyan-700 lg:hidden">
            <span>Ver orden <span id="mobileOrderCount"></span></span>
            <span class="flex items-center gap-2"><span id="mobileOrderTotal" class="tabular-nums"></span><i class="bi bi-arrow-down" aria-hidden="true"></i></span>
        </button>

        {{-- Columna Derecha: Carrito --}}
        <div class="w-full lg:w-1/2 lg:flex-1 flex flex-col bg-slate-50 lg:min-h-0">
            {{-- Header Carrito --}}
            <div class="px-4 py-3 bg-white border-b border-slate-200 flex items-center justify-between">
                <h2 id="cartHeading" tabindex="-1" class="font-semibold text-slate-900">
                    <i class="bi bi-cart3 mr-2" aria-hidden="true"></i>Orden actual<span id="cartItemCount" class="font-normal text-slate-500"></span>
                </h2>
                <button type="button" onclick="cart.clear()" id="clearCartBtn" class="min-h-11 shrink-0 whitespace-nowrap px-2 text-sm text-red-600 hover:text-red-700 hidden">
                    <i class="bi bi-trash mr-1"></i>Vaciar
                </button>
            </div>

            {{-- Items del carrito (lista compacta tipo tabla) --}}
            <div class="lg:flex-1 lg:overflow-auto" id="cartItems">
                <div class="text-center text-slate-500 py-8 px-4" id="emptyCartMessage">
                    <i class="bi bi-cart text-4xl text-slate-300 mb-3 block"></i>
                    <p>Agrega productos para comenzar</p>
                </div>
            </div>

            {{-- Totales y cobro, separados de los artículos del carrito. --}}
            <div class="bg-white border-t border-slate-200 p-3 lg:flex-shrink-0 rounded-t-2xl lg:rounded-none">
                {{-- Subtotal / descuento / total en una sola fila --}}
                <div class="flex items-center justify-between gap-3 mb-2 text-sm">
                    <div class="flex flex-wrap items-center gap-x-3 gap-y-0.5 text-slate-500 min-w-0">
                        <span>Subtotal <span id="subtotal" class="text-slate-700 tabular-nums">{{ setting('currency_symbol', '$') }}0.00</span></span>
                        <span id="discountRow" class="text-emerald-600 hidden">Desc. <span id="discountAmount" class="tabular-nums">-{{ setting('currency_symbol', '$') }}0.00</span></span>
                    </div>
                    <div class="text-right shrink-0 whitespace-nowrap">
                        <span class="text-xs text-slate-400 mr-1">Total</span>
                        <span id="total" class="text-xl font-bold text-slate-900 tabular-nums">{{ setting('currency_symbol', '$') }}0.00</span>
                    </div>
                </div>

                {{-- Método de pago + monto recibido + cambio, todo en una fila --}}
                <div class="flex flex-col items-stretch gap-2 mb-2 sm:flex-row">
                    <select id="paymentMethod" aria-label="Método de pago" class="min-h-11 flex-1 min-w-0 px-2 py-2 border border-slate-300 rounded-lg focus:ring-2 focus:ring-cyan-600 focus:border-cyan-600 outline-none sm:text-sm">
                        <option value="efectivo">Efectivo</option>
                        <option value="tarjeta">Tarjeta</option>
                        <option value="transferencia">Transferencia</option>
                        <option value="mixto">Pago combinado</option>
                    </select>

                    <div id="cashAmountSection" class="flex items-stretch gap-2 flex-1 min-w-0">
                        <div class="relative flex-1 min-w-0">
                            <span class="absolute left-2 top-1/2 -translate-y-1/2 text-slate-500 text-sm pointer-events-none">{{ setting('currency_symbol', '$') }}</span>
                            <input type="number" id="amountReceived" step="0.01" min="0" placeholder="Recibido" aria-label="Monto recibido"
                                   inputmode="decimal" class="no-spinner w-full min-h-11 pl-5 pr-2 py-2 text-right sm:text-sm border border-slate-300 rounded-lg focus:ring-2 focus:ring-cyan-600 focus:border-cyan-600 outline-none">
                        </div>
                        <div class="shrink-0 flex flex-col justify-center px-2 rounded-lg bg-slate-50 border border-slate-200 text-right leading-tight">
                            <span class="text-xs font-medium text-slate-600">Cambio</span>
                            <span id="changeAmount" class="text-sm font-semibold text-slate-900 tabular-nums">{{ setting('currency_symbol', '$') }}0.00</span>
                        </div>
                    </div>
                </div>

                <div id="mixedPaymentSection" class="hidden mb-2 space-y-2">
                    <p class="text-xs text-slate-600">Ingresa los importes digitales; el resto se paga en efectivo.</p>
                    <div class="grid grid-cols-2 gap-2">
                        <label class="text-xs text-slate-600">Tarjeta
                            <input id="mixedCardAmount" type="number" min="0" step="0.01" inputmode="decimal" placeholder="0.00" class="mt-1 w-full min-h-11 px-2 py-2 text-base sm:text-sm border border-slate-300 rounded-lg focus:ring-2 focus:ring-cyan-500 outline-none">
                        </label>
                        <label class="text-xs text-slate-600">Transferencia
                            <input id="mixedTransferAmount" type="number" min="0" step="0.01" inputmode="decimal" placeholder="0.00" class="mt-1 w-full min-h-11 px-2 py-2 text-base sm:text-sm border border-slate-300 rounded-lg focus:ring-2 focus:ring-cyan-500 outline-none">
                        </label>
                    </div>
                    <p id="mixedCashDue" class="text-xs text-slate-600" aria-live="polite"></p>
                </div>

                <button id="checkoutBtn"
                        onclick="processCheckout()"
                        class="w-full py-3 bg-emerald-600 text-white font-medium rounded-lg hover:bg-emerald-700 disabled:bg-slate-300 disabled:cursor-not-allowed transition-colors flex items-center justify-center gap-2"
                        disabled>
                    <i class="bi bi-cash-coin"></i>
                     <span>Cobrar<span class="hidden lg:inline"> (F9)</span></span>
                </button>
            </div>
        </div>
    </div>

    {{-- Footer: Atajos (solo desktop, en mobile no hay teclado fisico) --}}
    <div class="hidden lg:flex bg-slate-800 text-white px-4 py-2 text-sm gap-6 flex-shrink-0">
        <span><kbd class="bg-slate-700 px-2 py-0.5 rounded text-xs">F2</kbd> Buscar</span>
        <span><kbd class="bg-slate-700 px-2 py-0.5 rounded text-xs">Enter</kbd> Agregar</span>
        <span><kbd class="bg-slate-700 px-2 py-0.5 rounded text-xs">F9</kbd> Cobrar</span>
        <span><kbd class="bg-slate-700 px-2 py-0.5 rounded text-xs">Esc</kbd> Cancelar</span>
    </div>
</div>

{{-- Toast Container --}}
<div id="toastContainer" class="fixed top-4 right-4 z-50 max-w-[calc(100%-2rem)] space-y-2 pointer-events-none print:hidden" role="status" aria-live="polite"></div>

{{-- Modal de Ticket / Resumen de Venta --}}
<dialog id="ticketModal" class="app-dialog bg-white rounded-lg w-sm overflow-y-auto" aria-labelledby="ticketTitle">
        <div class="flex justify-between items-center px-4 py-3 border-b border-slate-200">
            <h2 id="ticketTitle" class="font-semibold text-slate-900">
                <i class="bi bi-check-circle text-emerald-600 mr-1"></i>
                Venta completada
            </h2>
            <button type="button" id="closeTicketModalBtn" aria-label="Cerrar ticket" class="size-11 shrink-0 text-slate-500 hover:text-slate-700"><i class="bi bi-x-lg" aria-hidden="true"></i></button>
        </div>

        <div id="ticketContent" class="p-4 font-mono text-xs leading-relaxed w-[80mm] max-w-full mx-auto"></div>

        <div class="flex gap-2 px-4 py-3 border-t border-slate-200">
            <button type="button" id="printTicketBtn"
                    class="flex-1 inline-flex items-center justify-center gap-2 px-4 py-2 bg-slate-800 hover:bg-slate-900 text-white text-sm font-medium rounded-lg transition-colors">
                <i class="bi bi-printer"></i>
                <span>Imprimir Ticket</span>
            </button>
            <button type="button" id="closeTicketBtn" autofocus
                    class="px-4 py-2 bg-slate-100 hover:bg-slate-200 text-slate-700 text-sm font-medium rounded-lg transition-colors">
                Cerrar
            </button>
        </div>
</dialog>

<style>
    /* Los +/- ya cubren el ajuste de cantidad/precio; las flechas nativas
       solo estorban (chiquitas y poco precisas en touch). */
    .no-spinner::-webkit-outer-spin-button,
    .no-spinner::-webkit-inner-spin-button {
        -webkit-appearance: none;
        margin: 0;
    }
    .no-spinner {
        -moz-appearance: textfield;
    }
</style>
@endsection

@section('scripts')
<script>
document.addEventListener('DOMContentLoaded', function() {
    // Estado del carrito (persistido en localStorage por caja, para no perder
    // la venta en curso si se recarga la pagina o se navega por accidente)
    const CART_STORAGE_KEY = 'pos_cart_v3_{{ auth()->id() }}_{{ $cashRegister->id }}';
    let currentOrderKey = null;
    let checkoutBusy = false;
    let checkoutReady = false;
    document.getElementById('posSurface').inert = true;

    // Datos configurables del ticket y de los montos en pantalla. Van antes
    // de cart.load()/cart.render() (mas abajo, pero se ejecutan de inmediato)
    // porque esos si corren en cuanto carga la pagina: si esto se declarara
    // despues de esa llamada, seria un ReferenceError por temporal dead zone.
    const currencySymbol = @json(setting('currency_symbol', '$'));
    const businessName = @json(setting('business_name', setting('site_name')));
    const businessAddress = @json(setting('business_address'));
    const businessPhone = @json(setting('business_phone'));
    const businessTaxId = @json(setting('business_tax_id'));
    const ticketFooter = @json(setting('ticket_footer', '¡Gracias por su compra!'));

    // Para el ticket de una venta cobrada sin conexion (el servidor no
    // participa en ese momento, asi que estos datos hay que traerlos ya
    // renderizados desde el backend).
    const branchName = @json($branch->name);
    const cashierName = @json(auth()->user()->name);

    // Registrado por resources/js/app.js (modulo, se ejecuta antes que este
    // script porque los modulos @@vite son "deferred" y corren antes de DOMContentLoaded).
    const PosOffline = window.PosOffline;
    const desktopPos = window.matchMedia('(min-width: 64rem)');
    const mobileOrderLink = document.getElementById('mobileOrderLink');
    mobileOrderLink.addEventListener('click', () => document.getElementById('cartHeading').focus());

    const cart = {
        items: [],

        save(strict = false) {
            try {
                localStorage.setItem(CART_STORAGE_KEY, JSON.stringify({ items: this.items, orderKey: currentOrderKey }));
            } catch (e) {
                if (strict) throw new Error('No se pudo proteger el cobro en este navegador. Libera espacio antes de vender.');
            }
        },

        load() {
            try {
                const saved = localStorage.getItem(CART_STORAGE_KEY);
                if (saved) {
                    const draft = JSON.parse(saved);
                    this.items = draft.items || [];
                    currentOrderKey = draft.orderKey || null;
                }
            } catch (e) {
                this.items = [];
            }
        },

        // Un producto se puede vender de varias formas (pza, kg, caja). Cada
        // forma es una linea aparte del carrito, identificada por producto +
        // tipo de venta, con su propio precio y su factor hacia la unidad base.
        saleTypesOf(product) {
            if (product.sale_types && product.sale_types.length > 0) {
                return product.sale_types;
            }

            // Respaldo por si el producto viene de una respuesta sin tipos
            return [{
                sale_type_id: null,
                name: product.unit || 'Unidad',
                unit: product.unit,
                is_default: true,
                conversion_factor: 1,
                allows_decimals: product.allows_decimals,
                price_retail: product.price_retail,
                price_wholesale: product.price_wholesale,
                price_super_wholesale: product.price_super_wholesale,
                min_wholesale_qty: product.min_wholesale_qty,
                min_super_wholesale_qty: product.min_super_wholesale_qty,
            }];
        },

        keyFor(productId, saleTypeId) {
            return `${productId}:${saleTypeId ?? 'default'}`;
        },

        // Los datos que cambian al elegir otro tipo de venta de la misma linea
        applyOption(item, option) {
            item.sale_type_id = option.sale_type_id;
            item.sale_type_name = option.name;
            item.unit = option.unit;
            item.conversion_factor = parseFloat(option.conversion_factor) || 1;
            item.allows_decimals = option.allows_decimals;
            item.price_retail = option.price_retail;
            item.price_wholesale = option.price_wholesale;
            item.price_super_wholesale = option.price_super_wholesale;
            item.min_wholesale_qty = option.min_wholesale_qty;
            item.min_super_wholesale_qty = option.min_super_wholesale_qty;
            item.key = this.keyFor(item.product_id, option.sale_type_id);
            return item;
        },

        // Unidades base ya comprometidas por las OTRAS lineas del mismo
        // producto: todas comparten el mismo stock.
        baseUsedByOtherLines(item) {
            return this.items
                .filter(i => i.product_id === item.product_id && i.key !== item.key)
                .reduce((sum, i) => sum + (i.quantity * (i.conversion_factor || 1)), 0);
        },

        // Cantidad maxima vendible de una linea, en las unidades de su tipo
        maxQuantityFor(item) {
            const available = item.stock - this.baseUsedByOtherLines(item);
            return Math.max(0, available / (item.conversion_factor || 1));
        },

        add(product) {
            const options = this.saleTypesOf(product);
            const option = options.find(o => o.is_default) || options[0];
            const key = this.keyFor(product.id, option.sale_type_id);
            const existing = this.items.find(i => i.key === key);

            if (existing) {
                this.updateQuantity(key, existing.quantity + 1);
                return;
            }

            if (product.stock <= 0) {
                showToast('Producto sin stock', 'error');
                return;
            }

            const item = this.applyOption({
                product_id: product.id,
                name: product.name,
                quantity: 1,
                custom_price: false,
                cost: product.cost,
                stock: product.stock,
                sale_types: options,
                // Mayoreo automatico apagado: la linea siempre cobra menudeo
                auto_wholesale: product.auto_wholesale !== false,
            }, option);

            // Con menos de una unidad disponible (ej. 0.75 L) un tipo de venta
            // que admite decimales se agrega por la fraccion que queda, en vez
            // de rechazarse por pedir 1 completa (antes esto bloqueaba
            // agregar el producto aunque si hubiera algo que vender).
            const maxQty = this.maxQuantityFor(item);
            if (item.allows_decimals && maxQty > 0 && maxQty < item.quantity) {
                item.quantity = Math.floor(maxQty * 100) / 100;
            }

            if (item.quantity <= 0 || item.quantity > maxQty) {
                showToast('Stock insuficiente', 'error');
                return;
            }

            item.unit_price = this.getPriceForQuantity(item, item.quantity);
            this.items.push(item);
            this.render();
        },

        // Cambiar el tipo de venta de una linea (ej. de pza a caja)
        setSaleType(key, saleTypeId) {
            const item = this.items.find(i => i.key === key);
            if (!item) return;

            const option = (item.sale_types || []).find(o => String(o.sale_type_id) === String(saleTypeId));
            if (!option || option.sale_type_id === item.sale_type_id) return;

            const targetKey = this.keyFor(item.product_id, option.sale_type_id);
            const existing = this.items.find(i => i.key === targetKey);
            const quantity = item.quantity;

            // La linea vieja se va: si ya existia una del tipo destino, las
            // cantidades se suman en esa en vez de dejar dos lineas iguales.
            this.items = this.items.filter(i => i.key !== key);

            const target = existing || this.applyOption(item, option);
            if (existing) {
                target.quantity += quantity;
            }

            // Al recortar por stock hay que respetar el paso del tipo: 1.25
            // cajas no existe, aunque el stock alcance para 1.25.
            const maxQty = this.maxQuantityFor(target);
            if (target.quantity > maxQty) {
                target.quantity = target.allows_decimals
                    ? Math.floor(maxQty * 100) / 100
                    : Math.floor(maxQty);
                showToast('Stock insuficiente para esa cantidad', 'error');
            }

            if (target.quantity <= 0) {
                this.items = this.items.filter(i => i.key !== target.key);
                this.render();
                return;
            }

            if (!existing) {
                this.items.push(target);
            }

            target.custom_price = false;
            target.unit_price = this.getPriceForQuantity(target, target.quantity);
            this.render();
        },

        getPriceForQuantity(product, qty) {
            // undefined (carrito viejo en localStorage) cuenta como activo
            if (product.auto_wholesale !== false) {
                if (product.min_super_wholesale_qty && qty >= product.min_super_wholesale_qty) {
                    return product.price_super_wholesale;
                }
                if (product.min_wholesale_qty && qty >= product.min_wholesale_qty) {
                    return product.price_wholesale;
                }
            }
            return product.price_retail;
        },

        getPriceLevelName(product, qty) {
            if (product.auto_wholesale !== false) {
                if (product.min_super_wholesale_qty && qty >= product.min_super_wholesale_qty) {
                    return 'Super Mayoreo';
                }
                if (product.min_wholesale_qty && qty >= product.min_wholesale_qty) {
                    return 'Mayoreo';
                }
            }
            return 'Menudeo';
        },

        updateQuantity(key, quantity) {
            const item = this.items.find(i => i.key === key);
            if (!item) return;

            const step = item.allows_decimals ? 0.01 : 1;
            quantity = Math.round(quantity / step) * step;
            quantity = Math.max(0, quantity);

            if (quantity <= 0) {
                this.remove(key);
                return;
            }

            // El tope esta en unidades base: 3 cajas de 24 son 72 piezas, y si
            // el mismo producto ya va suelto en otra linea, esa parte tambien cuenta.
            if (quantity > this.maxQuantityFor(item) + 1e-9) {
                showToast('Stock insuficiente', 'error');
                this.render(); // revierte el input al valor real (evita que se quede mostrando la cantidad rechazada)
                return;
            }

            item.quantity = quantity;

            // Si el precio fue modificado a mano, se respeta al cambiar la
            // cantidad (para que el descuento aplicado no se pierda); pero si
            // el nuevo precio de lista (por ejemplo al cruzar a mayoreo) queda
            // por debajo del precio manual, ya no tiene sentido como
            // "descuento" y se vuelve a autocalcular.
            const tierPrice = this.getPriceForQuantity(item, quantity);
            if (!item.custom_price || item.unit_price >= tierPrice) {
                item.unit_price = tierPrice;
                item.custom_price = false;
            }
            this.render();
        },

        setPrice(key, price) {
            const item = this.items.find(i => i.key === key);
            if (!item) return;

            if (isNaN(price) || price < 0) {
                this.render(); // revierte el input al valor real
                return;
            }

            const tierPrice = this.getPriceForQuantity(item, item.quantity);
            if (price > tierPrice) {
                showToast('El precio no puede ser mayor al precio de lista ($' + tierPrice.toFixed(2) + ')', 'error');
                this.render();
                return;
            }

            item.unit_price = price;
            item.custom_price = price !== tierPrice;
            this.render();
        },

        resetPrice(key) {
            const item = this.items.find(i => i.key === key);
            if (!item) return;
            item.unit_price = this.getPriceForQuantity(item, item.quantity);
            item.custom_price = false;
            this.render();
        },

        // "Vender por importe": el cajero teclea cuanto se va a cobrar (util
        // para granel, ej. "$50 de queso") y la cantidad (peso/volumen) se
        // recalcula sola. Se apoya en updateQuantity para heredar su mismo
        // tope de stock y su misma logica de mayoreo/descuento, en vez de
        // duplicarla aqui (evita que ambas formas de editar la linea puedan
        // quedar en desacuerdo).
        setAmount(key, amount) {
            const item = this.items.find(i => i.key === key);
            if (!item) return;

            if (isNaN(amount) || amount < 0) {
                this.render(); // revierte el input al valor real
                return;
            }

            const price = item.unit_price || this.getPriceForQuantity(item, item.quantity);
            if (price <= 0) {
                this.render();
                return;
            }

            this.updateQuantity(key, amount / price);
        },

        remove(key) {
            this.items = this.items.filter(i => i.key !== key);
            this.render();
        },

        clear() {
            if (this.items.length === 0) {
                this.empty();
                return;
            }

            ConfirmModal.show({
                title: 'Vaciar carrito',
                message: '¿Vaciar el carrito? Se quitarán todos los productos capturados.',
                confirmText: 'Vaciar',
                onConfirm: () => this.empty(),
            });
        },

        empty() {
            this.items = [];
            this.render();
            if (typeof resetCashAmount === 'function') resetCashAmount();
        },

        getTotal() {
            return this.items.reduce((sum, item) => sum + (item.quantity * item.unit_price), 0);
        },

        getDiscountTotal() {
            return this.items.reduce((sum, item) => {
                const tierPrice = this.getPriceForQuantity(item, item.quantity);
                return sum + Math.max(0, (tierPrice - item.unit_price) * item.quantity);
            }, 0);
        },

        render() {
            const container = document.getElementById('cartItems');
            const checkoutBtn = document.getElementById('checkoutBtn');
            const clearBtn = document.getElementById('clearCartBtn');
            const emptyMessage = document.getElementById('emptyCartMessage');

            if (this.items.length === 0) {
                container.innerHTML = `
                    <div class="text-center text-slate-500 py-8 px-4" id="emptyCartMessage">
                        <i class="bi bi-cart text-4xl text-slate-300 mb-3 block"></i>
                        <p>Agrega productos para comenzar</p>
                    </div>
                `;
                checkoutBtn.disabled = true;
                clearBtn.classList.add('hidden');
                mobileOrderLink.classList.add('hidden');
                mobileOrderLink.classList.remove('max-lg:flex');
                document.getElementById('cartItemCount').textContent = '';
                document.getElementById('subtotal').textContent = currencySymbol + '0.00';
                document.getElementById('total').textContent = currencySymbol + '0.00';
                document.getElementById('discountRow').classList.add('hidden');
                document.getElementById('discountAmount').textContent = '-' + currencySymbol + '0.00';
                this.save();
                return;
            }

            clearBtn.classList.remove('hidden');
            mobileOrderLink.classList.remove('hidden');
            mobileOrderLink.classList.add('max-lg:flex');

            const rows = this.items.map(item => {
                const priceLevel = this.getPriceLevelName(item, item.quantity);
                const isWholesale = priceLevel !== 'Menudeo';
                const tierPrice = this.getPriceForQuantity(item, item.quantity);
                const lineDiscount = Math.max(0, (tierPrice - item.unit_price) * item.quantity);

                const qtyInputMode = item.allows_decimals ? 'decimal' : 'numeric';
                const qtyStep = item.allows_decimals ? 0.5 : 1;
                const maxQty = this.maxQuantityFor(item);
                const saleTypes = item.sale_types || [];
                const atMax = item.quantity >= maxQty;
                const safeName = escapeHtml(item.name);

                const badge = isWholesale
                    ? `<span class="ml-1 align-middle text-[10px] px-1 rounded bg-purple-100 text-purple-700 whitespace-nowrap" title="${escapeHtml(priceLevel)}">${priceLevel === 'Super Mayoreo' ? 'S.May' : 'May'}</span>`
                    : '';

                const warn = atMax
                    ? `<i class="bi bi-exclamation-triangle-fill text-amber-500 text-[11px] ml-1 align-middle" title="Stock máximo alcanzado (${maxQty})"></i>`
                    : '';

                // El selector de tipo de venta solo aparece cuando hay de donde
                // escoger; va en una micro-fila bajo el nombre para no romper la fila.
                const typeRow = saleTypes.length > 1 ? `
                    <select onchange="cart.setSaleType('${item.key}', this.value)"
                            aria-label="Tipo de venta de ${safeName}"
                            class="mt-0.5 max-w-full text-[11px] leading-none border border-slate-200 rounded px-1 py-0.5 text-slate-500 bg-white focus:ring-1 focus:ring-cyan-500 outline-none">
                        ${saleTypes.map(o => `<option value="${o.sale_type_id}" ${o.sale_type_id === item.sale_type_id ? 'selected' : ''}>${escapeHtml(o.name)} (${escapeHtml(o.unit)})</option>`).join('')}
                    </select>` : '';

                // Ranura fija: mantiene alineadas las columnas haya o no descuento
                const revert = lineDiscount > 0
                    ? `<button type="button" onclick="cart.resetPrice('${item.key}')" title="Quitar descuento" aria-label="Quitar descuento de ${safeName}" class="size-11 lg:w-7 lg:h-8 self-end lg:self-auto shrink-0 flex items-center justify-center text-emerald-600 hover:text-emerald-800"><i class="bi bi-arrow-counterclockwise" aria-hidden="true"></i></button>`
                    : '<span class="lg:w-7 shrink-0"></span>';

                // Vender por importe: solo para tipos a granel/peso/volumen. El
                // total se vuelve editable y, al cambiarlo, la cantidad se
                // recalcula (ver setAmount); en piezas el total sigue siendo
                // de solo lectura porque ahi la cantidad ya es un entero facil
                // de teclear directamente.
                const totalCell = item.allows_decimals
                    ? `<div class="relative w-full lg:w-[4.5rem] shrink-0">
                        <span class="absolute left-1 top-1/2 -translate-y-1/2 text-[11px] text-slate-400 pointer-events-none">${currencySymbol}</span>
                        <input type="number"
                               inputmode="decimal"
                               value="${(item.quantity * item.unit_price).toFixed(2)}"
                               step="0.01"
                               min="0"
                               aria-label="Importe a cobrar de ${safeName}"
                               title="Cambia el importe: la cantidad (${escapeHtml(item.unit)}) se ajusta sola"
                               class="no-spinner w-full min-h-11 lg:min-h-8 pl-4 pr-2 text-right rounded border border-slate-300 font-semibold tabular-nums focus:ring-1 focus:ring-cyan-600 outline-none"
                               onchange="cart.setAmount('${item.key}', parseFloat(this.value))">
                    </div>`
                    : `<div class="text-right font-semibold text-slate-900 tabular-nums lg:w-[4.5rem] shrink-0">${currencySymbol}${(item.quantity * item.unit_price).toFixed(2)}</div>`;

                return `
                <div class="grid grid-cols-[auto_minmax(0,1fr)_auto] items-center gap-2 px-3 py-3 lg:flex lg:gap-1.5 lg:p-2 border-b border-slate-200 bg-white hover:bg-slate-50 text-sm" data-cart-key="${item.key}">
                    <div class="col-span-3 lg:flex-1 min-w-0">
                        <div class="[overflow-wrap:anywhere] text-slate-900"><span class="font-medium">${safeName}</span>${badge}${warn}</div>
                        ${typeRow}
                    </div>

                    <div class="shrink-0">
                      <span class="block lg:hidden text-xs font-medium text-slate-600 mb-1">Cantidad</span>
                      <div class="flex items-center">
                        <button onclick="cart.updateQuantity('${item.key}', ${item.quantity - qtyStep})"
                                aria-label="Disminuir cantidad de ${safeName}"
                                class="size-11 lg:w-7 lg:h-8 rounded-l bg-slate-100 hover:bg-slate-200 active:bg-slate-300 flex items-center justify-center text-slate-700"><i class="bi bi-dash" aria-hidden="true"></i></button>
                        <input type="number"
                               inputmode="${qtyInputMode}"
                               value="${item.quantity}"
                               step="${item.allows_decimals ? '0.01' : '1'}"
                               min="0.01"
                               max="${maxQty}"
                               aria-label="Cantidad de ${safeName}"
                               class="no-spinner w-10 h-11 lg:h-8 text-base lg:text-sm text-center border-y border-slate-300 focus:ring-1 focus:ring-cyan-600 outline-none tabular-nums"
                               onchange="cart.updateQuantity('${item.key}', parseFloat(this.value) || 0)">
                        <button onclick="cart.updateQuantity('${item.key}', ${item.quantity + qtyStep})"
                                aria-label="Aumentar cantidad de ${safeName}"
                                class="size-11 lg:w-7 lg:h-8 rounded-r bg-slate-100 hover:bg-slate-200 active:bg-slate-300 flex items-center justify-center text-slate-700"><i class="bi bi-plus" aria-hidden="true"></i></button>
                      </div>
                    </div>

                    <div class="min-w-0 lg:w-[4.75rem] lg:shrink-0">
                      <span class="block lg:hidden text-xs font-medium text-slate-600 mb-1">Precio c/u</span>
                      <div class="relative">
                        <span class="absolute left-1.5 top-1/2 -translate-y-1/2 text-xs pointer-events-none ${item.custom_price ? 'text-emerald-600' : 'text-slate-500'}">${escapeHtml(currencySymbol)}</span>
                        <input type="number"
                               inputmode="decimal"
                               value="${(+item.unit_price).toFixed(2)}"
                               step="0.01"
                               min="0"
                               max="${tierPrice}"
                               aria-label="Precio unitario de ${safeName}"
                               title="Precio c/u (máx ${currencySymbol}${(+tierPrice).toFixed(2)})"
                               class="no-spinner w-full h-11 lg:h-8 text-base lg:text-sm pl-4 pr-1 text-right rounded border tabular-nums focus:ring-1 focus:ring-cyan-600 outline-none ${item.custom_price ? 'border-emerald-400 bg-emerald-50 text-emerald-700' : 'border-slate-300'}"
                               onchange="cart.setPrice('${item.key}', parseFloat(this.value))">
                      </div>
                    </div>
                    ${revert}

                    <div class="col-span-2 flex items-center gap-3 justify-between lg:block">
                        <span class="lg:hidden text-xs font-medium text-slate-600">Importe</span>
                        <div class="min-w-0">${totalCell}</div>
                    </div>

                    <button onclick="cart.remove('${item.key}')"
                             aria-label="Quitar ${safeName} del carrito"
                             class="size-11 lg:w-8 lg:h-8 shrink-0 flex items-center justify-center text-slate-600 hover:text-red-600 hover:bg-red-50 rounded"><i class="bi bi-trash" aria-hidden="true"></i></button>
                </div>`;
            }).join('');

            const header = `
                <div class="hidden lg:sticky lg:top-0 z-10 lg:flex items-center gap-1.5 px-2 py-1 bg-slate-100 border-b border-slate-200 text-xs font-semibold text-slate-600">
                    <div class="flex-1 min-w-0">Producto</div>
                    <div class="w-24 text-center shrink-0">Cant.</div>
                    <div class="w-[4.75rem] text-center shrink-0">Precio c/u</div>
                    <span class="w-7 shrink-0"></span>
                    <div class="w-[4.5rem] text-right shrink-0">Importe</div>
                    <span class="w-8 shrink-0"></span>
                </div>`;

            const focusedControl = document.activeElement;
            const focusedRow = focusedControl?.closest('[data-cart-key]');
            const focusedLabel = focusedControl?.getAttribute('aria-label');
            container.innerHTML = header + rows;
            if (focusedRow && focusedLabel) {
                const row = [...container.querySelectorAll('[data-cart-key]')]
                    .find(element => element.dataset.cartKey === focusedRow.dataset.cartKey);
                const control = [...(row?.querySelectorAll('[aria-label]') ?? [])]
                    .find(element => element.getAttribute('aria-label') === focusedLabel);
                (control ?? document.getElementById('cartHeading')).focus({ preventScroll: true });
            }

            const total = this.getTotal();
            const discountTotal = this.getDiscountTotal();
            const listSubtotal = total + discountTotal;
            const totalItems = this.items.reduce((sum, item) => sum + item.quantity, 0);
            const totalItemsLabel = totalItems % 1 === 0 ? totalItems : totalItems.toFixed(2);
            document.getElementById('cartItemCount').textContent = ` · ${totalItemsLabel} articulo${totalItems === 1 ? '' : 's'}`;
            document.getElementById('mobileOrderCount').textContent = `(${totalItemsLabel})`;
            document.getElementById('mobileOrderTotal').textContent = currencySymbol + total.toFixed(2);
            document.getElementById('subtotal').textContent = currencySymbol + listSubtotal.toFixed(2);
            document.getElementById('total').textContent = currencySymbol + total.toFixed(2);
            document.getElementById('discountRow').classList.toggle('hidden', discountTotal <= 0);
            document.getElementById('discountAmount').textContent = '-' + currencySymbol + discountTotal.toFixed(2);
            checkoutBtn.disabled = !checkoutReady || checkoutBusy;
            this.save();
            if (typeof updateChangeDisplay === 'function') updateChangeDisplay();
        },

        toPayload() {
            return this.items.map(item => ({
                product_id: item.product_id,
                sale_type_id: item.sale_type_id,
                quantity: item.quantity,
                unit_price: item.unit_price,
            }));
        }
    };

    // Hacer cart global
    window.cart = cart;

    // Pago en efectivo: monto recibido y cambio.
    // Mientras el cajero no toque el campo a mano, se mantiene igual al
    // total (pago exacto = cero pasos extra); en cuanto lo edita, deja de
    // autocompletarse hasta la siguiente venta.
    // Nota: esto debe inicializarse antes de cart.render(), porque render()
    // llama a updateChangeDisplay() y paymentMethodSelect es const (TDZ).
    const paymentMethodSelect = document.getElementById('paymentMethod');
    const cashAmountSection = document.getElementById('cashAmountSection');
    const amountReceivedInput = document.getElementById('amountReceived');
    const changeAmountEl = document.getElementById('changeAmount');
    const mixedPaymentSection = document.getElementById('mixedPaymentSection');
    const mixedCardAmount = document.getElementById('mixedCardAmount');
    const mixedTransferAmount = document.getElementById('mixedTransferAmount');
    const mixedCashDue = document.getElementById('mixedCashDue');
    let amountManuallyEdited = false;

    function cashDue() {
        const totalCents = Math.round(cart.getTotal() * 100);
        if (paymentMethodSelect.value !== 'mixto') return totalCents / 100;
        const digitalCents = Math.round((parseFloat(mixedCardAmount.value) || 0) * 100)
            + Math.round((parseFloat(mixedTransferAmount.value) || 0) * 100);
        return (totalCents - digitalCents) / 100;
    }

    function updateChangeDisplay() {
        const mixed = paymentMethodSelect.value === 'mixto';
        if (paymentMethodSelect.value !== 'efectivo' && !mixed) return;
        const due = cashDue();
        if (mixed) {
            mixedCashDue.textContent = due < 0
                ? 'Los importes digitales superan el total.'
                : `Efectivo restante: ${currencySymbol}${due.toFixed(2)}`;
            cashAmountSection.classList.toggle('hidden', due <= 0);
        }
        if (!amountManuallyEdited) {
            amountReceivedInput.value = Math.max(0, due).toFixed(2);
        }
        const received = parseFloat(amountReceivedInput.value) || 0;
        const change = received - due;
        changeAmountEl.textContent = currencySymbol + Math.abs(change).toFixed(2);
        changeAmountEl.classList.toggle('text-red-600', change < 0);
        changeAmountEl.classList.toggle('text-slate-900', change >= 0);
    }

    function resetCashAmount() {
        amountManuallyEdited = false;
        updateChangeDisplay();
    }

    function toggleCashSection() {
        const isCash = paymentMethodSelect.value === 'efectivo';
        const isMixed = paymentMethodSelect.value === 'mixto';
        mixedPaymentSection.classList.toggle('hidden', !isMixed);
        cashAmountSection.classList.toggle('hidden', !isCash && !isMixed);
        if (isCash || isMixed) {
            resetCashAmount();
        }
    }

    paymentMethodSelect.addEventListener('change', toggleCashSection);
    [mixedCardAmount, mixedTransferAmount].forEach(input => input.addEventListener('input', resetCashAmount));
    amountReceivedInput.addEventListener('input', function() {
        amountManuallyEdited = true;
        updateChangeDisplay();
    });
    toggleCashSection();

    // Restaurar carrito guardado (si la pagina se recargo con una venta en curso)
    cart.load();
    if (cart.items.length > 0) {
        showToast('Se restauro tu venta en curso', 'info');
    }
    cart.render();

    // Busqueda con debounce
    const searchInput = document.getElementById('searchInput');
    const allBranchesCheckbox = document.getElementById('allBranches');
    const searchResults = document.getElementById('searchResults');
    let debounceTimer;
    let lastResults = [];
    let lastQuery = null; // texto exacto al que corresponde lastResults (null = aun no hay busqueda estable)
    let searchToken = 0;
    let highlightIndex = -1;

    // Busquedas recientes: se guardan por dispositivo (no por caja) para
    // llenar el panel de busqueda con algo util en vez de espacio vacio,
    // y solo se registran busquedas que terminaron en un producto agregado
    // (asi no se ensucia con cada tecla que se va escribiendo).
    const RECENT_SEARCHES_KEY = 'pos_recent_searches';
    const MAX_RECENT_SEARCHES = 8;
    let recentSearches = [];

    function loadRecentSearches() {
        try {
            recentSearches = JSON.parse(localStorage.getItem(RECENT_SEARCHES_KEY)) || [];
        } catch (e) {
            recentSearches = [];
        }
    }

    function recordRecentSearch(query) {
        if (!query) return;
        recentSearches = recentSearches.filter(q => q.toLowerCase() !== query.toLowerCase());
        recentSearches.unshift(query);
        recentSearches = recentSearches.slice(0, MAX_RECENT_SEARCHES);
        try {
            localStorage.setItem(RECENT_SEARCHES_KEY, JSON.stringify(recentSearches));
        } catch (e) {
            // localStorage no disponible - no es fatal
        }
    }

    function showSearchPlaceholder() {
        if (recentSearches.length === 0) {
            searchResults.innerHTML = `
                <div class="text-center text-slate-500 py-4 lg:py-8">
                    <i class="bi bi-search text-4xl text-slate-300 mb-3 block"></i>
                    <p>Escribe para buscar productos...</p>
                    <p class="text-xs mt-1">o escanea un codigo de barras</p>
                </div>
            `;
            return;
        }

        searchResults.innerHTML = `
            <div class="text-center text-slate-400 mb-4">
                <i class="bi bi-search text-3xl text-slate-300 mb-2 block"></i>
                <p class="text-sm">Escribe para buscar o elige una búsqueda reciente</p>
            </div>
            <p class="text-xs font-medium text-slate-400 uppercase tracking-wide mb-2">
                <i class="bi bi-clock-history mr-1" aria-hidden="true"></i>Búsquedas recientes
            </p>
            <div class="flex flex-wrap gap-2">
                ${recentSearches.map(q => `
                    <button type="button"
                            class="recent-search-chip min-h-11 lg:min-h-8 px-3 py-1.5 bg-slate-100 hover:bg-slate-200 active:bg-slate-300 text-slate-700 text-sm rounded-full transition-colors"
                            data-query="${escapeHtml(q)}">
                        ${escapeHtml(q)}
                    </button>
                `).join('')}
            </div>
        `;
    }

    searchResults.addEventListener('click', function(e) {
        const chip = e.target.closest('.recent-search-chip');
        if (!chip) return;
        searchInput.value = chip.dataset.query;
        searchInput.focus();
        searchProducts();
    });

    function resetSearchState() {
        searchInput.value = '';
        lastResults = [];
        lastQuery = null;
        highlightIndex = -1;
        showSearchPlaceholder();
    }

    loadRecentSearches();
    showSearchPlaceholder();

    // --- Modo offline: catalogo local, indicador de conexion y ventas
    // pendientes de sincronizar (resources/js/pos/*.js) ---

    const connectionBadge = document.getElementById('connectionBadge');
    function renderConnectionBadge(online) {
        connectionBadge.className = online
            ? 'inline-flex items-center gap-1.5 text-xs font-medium px-2.5 py-1 rounded-full bg-emerald-100 text-emerald-700'
            : 'inline-flex items-center gap-1.5 text-xs font-medium px-2.5 py-1 rounded-full bg-red-100 text-red-700';
        connectionBadge.querySelector('i').className = online ? 'bi bi-wifi' : 'bi bi-wifi-off';
        connectionBadge.querySelector('span').textContent = online ? 'En línea' : 'Sin conexión';
    }

    const pendingSyncBadge = document.getElementById('pendingSyncBadge');
    const pendingSyncCountEl = document.getElementById('pendingSyncCount');
    const closeCashRegisterLink = document.getElementById('closeCashRegisterLink');

    async function updatePendingBadge() {
        const [pending, errors] = await Promise.all([
            PosOffline.outbox.pendingCount(),
            PosOffline.outbox.errorCount(),
        ]);
        const total = pending + errors;
        document.getElementById('backgroundSyncNotice').classList.toggle('hidden', total === 0 || PosOffline.sync.canSyncInBackground() !== false);

        pendingSyncBadge.classList.toggle('hidden', total === 0);
        pendingSyncBadge.classList.toggle('inline-flex', total > 0);
        pendingSyncCountEl.textContent = total;
        pendingSyncBadge.classList.toggle('bg-red-100', errors > 0);
        pendingSyncBadge.classList.toggle('text-red-700', errors > 0);
        pendingSyncBadge.classList.toggle('bg-amber-100', errors === 0);
        pendingSyncBadge.classList.toggle('text-amber-700', errors === 0);
        pendingSyncBadge.title = errors > 0
            ? `${errors} venta(s) fueron rechazadas al sincronizar, clic para reintentar`
            : 'Ventas cobradas sin internet, pendientes de enviar al servidor';

        // Cerrar la caja con ventas sin sincronizar las dejaria huerfanas
        // (la caja ya no existiria cuando se reintente el envio).
        if (total > 0) {
            closeCashRegisterLink.classList.add('pointer-events-none', 'opacity-40');
            closeCashRegisterLink.title = 'Hay ventas sin sincronizar. Espera a que se envien antes de cerrar caja.';
        } else {
            closeCashRegisterLink.classList.remove('pointer-events-none', 'opacity-40');
            closeCashRegisterLink.removeAttribute('title');
        }
    }

    pendingSyncBadge.addEventListener('click', function() {
        showToast('Sincronizando ventas pendientes...', 'info');
        PosOffline.sync.retryErrors().then(updatePendingBadge);
    });

    PosOffline.sync.onEvent(function(event) {
        if (event.type === 'synced') {
            showToast(`Venta ${event.record.offline_ref} sincronizada`, 'success');
        } else if (event.type === 'rejected') {
            showToast(`Una venta pendiente (${event.record.offline_ref}) fue rechazada: ${event.message || 'revisa el detalle en Ventas'}`, 'error');
        } else if (event.type === 'auth-required') {
            showToast('Inicia sesión con el usuario original para sincronizar las ventas pendientes.', 'warning');
        } else if (event.type === 'storage-error') {
            showToast('No se pudo acceder a las ventas guardadas. No borres los datos del navegador.', 'error');
        }
        updatePendingBadge();
    });

    PosOffline.connection.onChange(function(online) {
        renderConnectionBadge(online);
        if (online) PosOffline.catalog.refresh();
    });
    renderConnectionBadge(PosOffline.connection.isOnline());
    updatePendingBadge();

    // Catalogo: primero lo que ya haya en IndexedDB (para que la busqueda
    // funcione de inmediato si se abrio sin red), luego se intenta refrescar
    // desde el servidor. Se repite cada 5 min mientras haya conexion.
    PosOffline.catalog.loadFromDb().then(function() {
        if (searchInput.value.trim()) searchProducts();
        if (PosOffline.connection.isOnline()) return PosOffline.catalog.refresh();
    });
    setInterval(function() {
        if (PosOffline.connection.isOnline()) PosOffline.catalog.refresh();
    }, 5 * 60 * 1000);

    searchInput.addEventListener('input', function() {
        clearTimeout(debounceTimer);
        debounceTimer = setTimeout(() => searchProducts(), 300);
    });

    allBranchesCheckbox.addEventListener('change', () => {
        if (searchInput.value.trim()) searchProducts();
    });

    // La busqueda ya no le pega al servidor: pega siempre al catalogo local
    // (IndexedDB en memoria, ver resources/js/pos/catalog.js), con o sin
    // internet. Es sincrona, pero se conserva el "token" por si en algun
    // momento se vuelve a mezclar con algo async (evita que un resultado
    // viejo pise al mas reciente, como pasaba antes con el lector de
    // codigo de barras).
    function searchProducts(onComplete) {
        const query = searchInput.value.trim();
        const token = ++searchToken;

        if (query.length < 1) {
            showSearchPlaceholder();
            lastResults = [];
            lastQuery = null;
            highlightIndex = -1;
            if (onComplete) onComplete([]);
            return;
        }

        if (!PosOffline.catalog.isLoaded()) {
            searchResults.innerHTML = `
                <div class="text-center text-slate-500 py-8">
                    <i class="bi bi-hourglass-split text-4xl text-slate-300 mb-3 block animate-pulse"></i>
                    <p>Cargando catálogo...</p>
                </div>
            `;
            return;
        }

        const allBranches = allBranchesCheckbox.checked;
        const matches = PosOffline.catalog.search(query, { limit: 20 });

        // "Buscar en todas las sucursales" es solo una preferencia de
        // pantalla (el stock de la red se descarga siempre en el catalogo,
        // ver PosController::catalog): si esta apagado, se oculta el total
        // de otras sucursales igualando total_stock al stock local.
        const products = matches.map(p => allBranches ? p : { ...p, total_stock: p.stock });

        if (token !== searchToken) return;
        lastResults = products;
        lastQuery = query;
        renderSearchResults(products);
        if (onComplete) onComplete(products);
    }

    function renderSearchResults(products) {
        highlightIndex = products.length > 0 ? 0 : -1;
        const term = searchInput.value.trim().toLowerCase();

        if (products.length === 0) {
            searchResults.innerHTML = `
                <div class="text-center text-slate-500 py-8">
                    <i class="bi bi-search text-4xl text-slate-300 mb-3 block"></i>
                    <p>No se encontraron productos</p>
                </div>
            `;
            return;
        }

        searchResults.innerHTML = products.map((product, idx) => {
            const stockClass = {
                'out_of_stock': 'bg-red-100 text-red-700',
                'low_stock': 'bg-amber-100 text-amber-700',
                'in_stock': 'bg-emerald-100 text-emerald-700',
            }[product.stock_status];

            const isDisabled = product.stock <= 0;

            // Cuando el match vino de un apodo y no del nombre, se muestra cual:
            // si no, el cajero no entiende por que salio ese producto.
            const matchedAliases = (product.aliases || []).filter(a => a.toLowerCase().includes(term));
            const aliasNote = matchedAliases.length > 0
                ? `<span class="block text-xs text-slate-500 mt-0.5"><i class="bi bi-at mr-1" aria-hidden="true"></i>${matchedAliases.map(escapeHtml).join(', ')}</span>`
                : '';

            // "Buscar en todas las sucursales" no cambia que se pueda agregar
            // al carrito (solo se puede vender lo que hay en la sucursal
            // actual), pero si debe reflejarse en pantalla cuanto stock hay
            // en la red para que el cajero pueda informar al cliente.
            const otherBranchesStock = Math.max(0, (product.total_stock ?? product.stock) - product.stock);
            let stockLabel = product.stock <= 0 ? 'Sin stock aquí' : 'Stock: ' + product.stock;
            let otherBranchesNote = '';
            if (otherBranchesStock > 0) {
                otherBranchesNote = `<span class="block text-xs text-slate-500 mt-0.5">${otherBranchesStock} disponible${otherBranchesStock === 1 ? '' : 's'} en otras sucursales</span>`;
            }

            return `
                <button type="button" class="search-result-item block w-full text-left rounded-lg p-3 mb-2 border transition-colors ${isDisabled ? 'bg-slate-50 border-slate-200' : 'bg-white cursor-pointer border-slate-200 hover:border-cyan-600'} ${idx === highlightIndex ? 'border-cyan-400 bg-cyan-50' : ''}"
                     data-index="${idx}"
                     onmouseenter="highlightSearchResult(${idx})"
                     ${isDisabled ? 'disabled' : `onclick="addProductFromSearch(${product.id})"`}>
                    <span class="flex justify-between items-start gap-3">
                        <span class="flex-1 min-w-0 [overflow-wrap:anywhere]">
                            <span class="block font-medium text-slate-900">${escapeHtml(product.name)}</span>
                            <span class="block text-sm text-slate-500">${escapeHtml(product.department)} | ${escapeHtml(product.unit)}</span>
                            ${(product.sale_types || []).length > 1 ? `<span class="block text-xs text-cyan-700 mt-0.5"><i class="bi bi-tags mr-1" aria-hidden="true"></i>También por ${product.sale_types.filter(o => !o.is_default).map(o => escapeHtml(o.name)).join(', ')}</span>` : ''}
                            ${aliasNote}
                            ${product.barcode ? `<span class="block text-xs text-slate-500 mt-0.5">${escapeHtml(product.barcode)}</span>` : ''}
                        </span>
                        <span class="text-right max-w-[42%]">
                            <span class="block font-bold text-lg text-slate-900 tabular-nums">${escapeHtml(currencySymbol)}${parseFloat(product.price_retail).toFixed(2)}</span>
                            <span class="inline-block px-2 py-0.5 rounded-full text-xs ${stockClass}">
                                ${stockLabel}
                            </span>
                            ${otherBranchesNote}
                        </span>
                    </span>
                    ${product.min_wholesale_qty ? `
                        <span class="block mt-2 pt-2 border-t border-slate-100 text-xs text-slate-500">
                            <span class="mr-3">Mayoreo (${product.min_wholesale_qty}+): ${currencySymbol}${parseFloat(product.price_wholesale).toFixed(2)}</span>
                            ${product.min_super_wholesale_qty ? `<span>Super (${product.min_super_wholesale_qty}+): ${currencySymbol}${parseFloat(product.price_super_wholesale).toFixed(2)}</span>` : ''}
                        </span>
                    ` : ''}
                </button>
            `;
        }).join('');
    }

    window.highlightSearchResult = function(idx) {
        highlightIndex = idx;
        applyHighlight();
    };

    function applyHighlight() {
        searchResults.querySelectorAll('.search-result-item').forEach(function(el) {
            const idx = parseInt(el.dataset.index, 10);
            if (idx === highlightIndex) {
                el.classList.add('border-cyan-400', 'bg-cyan-50');
            } else {
                el.classList.remove('border-cyan-400', 'bg-cyan-50');
            }
        });
        const activeEl = searchResults.querySelector(`[data-index="${highlightIndex}"]`);
        if (activeEl) activeEl.scrollIntoView({ block: 'nearest' });
    }

    // Clic y Enter agregan el producto de la misma forma: el carrito ya
    // confirma visualmente el cambio, asi que no hace falta un toast extra
    // por cada producto (evita ruido al escanear varios seguidos), y ambos
    // gestos limpian la busqueda para dejarla lista para el siguiente producto.
    window.addProductFromSearch = function(productId) {
        const product = lastResults.find(p => p.id === productId);
        if (product) {
            cart.add(product);
            recordRecentSearch(searchInput.value.trim());
            resetSearchState();
        }
    };

    function addFromResults(products, index) {
        if (products.length === 0) return;
        const product = products[index] ?? products[0];
        if (product.stock > 0) {
            cart.add(product);
            recordRecentSearch(searchInput.value.trim());
            resetSearchState();
        } else {
            showToast('Producto sin stock', 'error');
        }
    }

    searchInput.addEventListener('keydown', function(e) {
        // Flechas: mover el resaltado entre los resultados visibles
        if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
            if (lastResults.length === 0) return;
            e.preventDefault();
            highlightIndex = e.key === 'ArrowDown'
                ? Math.min(highlightIndex + 1, lastResults.length - 1)
                : Math.max(highlightIndex - 1, 0);
            applyHighlight();
            return;
        }

        // Escape: primero limpia la busqueda (no cancela la venta completa).
        // stopPropagation evita que el listener global de Esc interprete el
        // mismo evento como "cancelar venta" cuando solo se queria borrar el buscador.
        if (e.key === 'Escape') {
            if (searchInput.value || lastResults.length > 0) {
                e.preventDefault();
                e.stopPropagation();
                resetSearchState();
            }
            return;
        }

        if (e.key !== 'Enter') return;
        e.preventDefault();

        // Si los resultados en pantalla ya corresponden exactamente a lo que
        // hay escrito, se usa el resaltado actual sin volver a consultar.
        const currentQuery = searchInput.value.trim();
        if (currentQuery === lastQuery && lastResults.length > 0) {
            addFromResults(lastResults, highlightIndex >= 0 ? highlightIndex : 0);
            return;
        }

        // Si no (o si el escaneo llego mas rapido que el debounce/la red),
        // se cancela lo pendiente y se dispara una busqueda fresca para el
        // texto actual, actuando solo sobre esa respuesta especifica (ver fix #2).
        clearTimeout(debounceTimer);
        searchProducts(function(products) {
            addFromResults(products, 0);
        });
    });

    // Checkout
    // La clave de idempotencia se genera una vez por venta y se reutiliza
    // en reintentos (por ejemplo si la respuesta se pierde por un corte de
    // red): el servidor detecta la clave repetida y regresa la misma venta
    // en vez de crear una duplicada. Solo se limpia tras un exito real.
    // Antes de permitir otro cobro, recuperar el diario durable. Un cobro
    // que quedó en vuelo no vuelve a convertirse en un carrito "nuevo".
    PosOffline.context.ready.then(async () => {
        if (currentOrderKey) {
            const record = await PosOffline.outbox.find(currentOrderKey);
            if (record) {
                currentOrderKey = null;
                cart.items = [];
                cart.save(true);
                showToast('Se recuperó el cobro anterior. Se conserva su misma clave de sincronización.', 'info');
                if (record.server_sale) openTicketModal(record.server_sale);
            }
        }
        checkoutReady = true;
        document.getElementById('posSurface').inert = false;
        cart.render();
    }).catch(error => {
        checkoutReady = false;
        document.getElementById('posSurface').inert = false;
        document.getElementById('checkoutBtn').disabled = true;
        showToast(error.message, 'error');
    });

    // Arma el "sale" que consume openTicketModal()/buildTicketHtml() para
    // una venta cobrada sin conexion, con la misma forma que
    // PosController::saleToArray() del lado del servidor. cartSnapshot debe
    // tomarse ANTES de vaciar el carrito.
    function buildOfflineTicketSale(offlineRef, soldAt, cartSnapshot, paymentMethod, amountReceived, total, payments, cashAmount) {
        const sale = {
            id: offlineRef,
            offline: true,
            date: new Date(soldAt).toLocaleString('es-MX'),
            branch: branchName,
            cashier: cashierName,
            payment_method: paymentMethod,
            payments: payments || [],
            subtotal: total,
            total: total,
            items_count: cartSnapshot.length,
            profit: null,
            items: cartSnapshot.map(item => ({
                name: item.name,
                unit: item.unit,
                sale_type: item.sale_type_name || null,
                quantity: item.quantity,
                unit_price: item.unit_price,
                total: item.quantity * item.unit_price,
            })),
        };

        if (amountReceived !== null) {
            sale.amount_received = amountReceived;
            sale.change = amountReceived - cashAmount;
        }

        return sale;
    }

    // Guarda la venta en la outbox (IndexedDB) para mandarla en cuanto haya
    // internet, descuenta el stock del catalogo local y muestra el ticket
    // con un folio provisional. Se usa tanto si ya se sabe que no hay red
    // como si el cobro normal fallo por un error de conexion a medio camino.
    async function checkoutOffline(record) {
        await PosOffline.outbox.update(record.idempotency_key, { offline: true });
        await PosOffline.catalog.applyLocalSaleDeduction(record.cart_snapshot.map(item => ({
            product_id: item.product_id,
            base_quantity: item.quantity * (item.conversion_factor || 1),
        })));

        const ticketSale = buildOfflineTicketSale(record.offline_ref, record.sold_at, record.cart_snapshot,
            record.payment_method, record.amount_received, record.total, record.payments, record.cash_amount);

        currentOrderKey = null;
        cart.items = [];
        cart.render();
        resetSearchState();
        resetCashAmount();
        openTicketModal(ticketSale);
        showToast(`Venta guardada con folio ${record.offline_ref}, pendiente de confirmar con el servidor`, 'warning');
        updatePendingBadge();
        await PosOffline.sync.scheduleBackgroundSync();
    }

    window.processCheckout = async function() {
        if (!checkoutReady || checkoutBusy || cart.items.length === 0) return;

        const paymentMethod = paymentMethodSelect.value;
        const total = cart.getTotal();
        let amountReceived = null;
        let payments = null;
        let cashAmount = paymentMethod === 'efectivo' ? total : 0;

        if (paymentMethod === 'mixto') {
            const inputs = [mixedCardAmount, mixedTransferAmount];
            if (inputs.some(input => input.value !== '' && (!input.validity.valid || !Number.isFinite(Number(input.value))))) {
                showToast('Ingresa importes válidos con hasta dos decimales.', 'error');
                return;
            }
            const card = Math.round((parseFloat(mixedCardAmount.value) || 0) * 100);
            const transfer = Math.round((parseFloat(mixedTransferAmount.value) || 0) * 100);
            const cash = Math.round(total * 100) - card - transfer;
            payments = [
                { method: 'efectivo', amount: cash / 100 },
                { method: 'tarjeta', amount: card / 100 },
                { method: 'transferencia', amount: transfer / 100 },
            ].filter(payment => payment.amount > 0);
            if (cash < 0 || payments.length < 2) {
                showToast('Distribuye el total entre al menos dos métodos de pago.', 'error');
                return;
            }
            cashAmount = cash / 100;
        }

        if (cashAmount > 0 || paymentMethod === 'efectivo') {
            amountReceived = parseFloat(amountReceivedInput.value) || 0;
            if (Math.round(amountReceived * 100) < Math.round(cashAmount * 100)) {
                showToast('El monto recibido es menor al total', 'error');
                return;
            }
        }

        const checkoutBtn = document.getElementById('checkoutBtn');
        const surface = document.getElementById('posSurface');
        checkoutBusy = true;
        surface.inert = true;
        checkoutBtn.disabled = true;
        checkoutBtn.innerHTML = '<i class="bi bi-hourglass-split animate-pulse mr-2"></i>Procesando...';

        try {
            await PosOffline.context.assertActive();
            if (!currentOrderKey) currentOrderKey = crypto.randomUUID();
            // La clave y la instantánea se persisten ANTES de hacer el POST.
            // Si se recarga aquí, se recuperan sin generar una venta distinta.
            cart.save(true);
            const record = await PosOffline.outbox.add({
                idempotency_key: currentOrderKey,
                context: PosOffline.context.get(),
                items: cart.toPayload(),
                cart_snapshot: cart.items.map(item => ({ ...item })),
                payment_method: paymentMethod,
                ...(payments ? { payments } : {}),
                sold_at: new Date().toISOString(),
                offline_ref: 'OFF-' + currentOrderKey.replace(/-/g, '').slice(0, 8).toUpperCase(),
                offline: !PosOffline.connection.isOnline(),
                amount_received: amountReceived,
                cash_amount: cashAmount,
                total,
            });
            // Registrar el trabajo antes de esperar el envío online, para
            // que el worker lo recupere si se cierra la pestaña en ese punto.
            await PosOffline.sync.scheduleBackgroundSync();
            if (!PosOffline.connection.isOnline()) {
                await checkoutOffline(record);
                return;
            }
            const result = await PosOffline.sync.send(record.idempotency_key);
            const latest = await PosOffline.outbox.find(record.idempotency_key);
            if (result.sale || latest?.status === 'synced') {
                const ticketSale = { ...(result.sale || latest.server_sale) };
                if (record.amount_received !== null) {
                    ticketSale.amount_received = record.amount_received;
                    ticketSale.change = record.amount_received - record.cash_amount;
                }
                currentOrderKey = null;
                cart.items = [];
                cart.render();
                resetSearchState();
                resetCashAmount();
                openTicketModal(ticketSale);
                // El recibo confirmado queda en el diario para recuperar
                // una recarga que ocurra antes de limpiar el carrito.
            } else if (result.rejected) {
                // Rechazo explícito online: no hubo venta. Se conserva el
                // carrito editable, no una venta incierta para reenviar.
                await PosOffline.outbox.remove(record.idempotency_key);
                currentOrderKey = null;
                cart.save(true);
                showToast(result.message || 'No se pudo procesar la venta.', 'error');
            } else {
                await checkoutOffline(record);
            }
        } catch (error) {
            // No convertir errores de almacenamiento en cobros exitosos.
            // Si ya se guardó el intento, bloquear otro cobro hasta recargar.
            if (currentOrderKey && await PosOffline.outbox.find(currentOrderKey).catch(() => null)) checkoutReady = false;
            showToast(error.message || 'No se pudo guardar el cobro. Recarga el POS antes de reintentar.', 'error');
        } finally {
            checkoutBusy = false;
            surface.inert = false;
            checkoutBtn.disabled = !checkoutReady || cart.items.length === 0;
            checkoutBtn.innerHTML = '<i class="bi bi-cash-coin"></i><span>Cobrar (F9)</span>';
        }
    };

    // Ticket / Resumen de venta
    const ticketModal = document.getElementById('ticketModal');
    const ticketContent = document.getElementById('ticketContent');
    const paymentMethodLabels = {
        efectivo: 'Efectivo',
        tarjeta: 'Tarjeta',
        transferencia: 'Transferencia',
        mixto: 'Combinado',
    };

    function escapeHtml(str) {
        const div = document.createElement('div');
        div.textContent = str;
        return div.innerHTML;
    }

    function buildTicketHtml(sale) {
        const itemsHtml = sale.items.map(item => `
            <div class="flex justify-between gap-2">
                <span>${item.quantity}${item.unit ? ' ' + escapeHtml(item.unit) : ''} x ${escapeHtml(item.name)}</span>
                <span class="whitespace-nowrap">${currencySymbol}${item.total.toFixed(2)}</span>
            </div>
        `).join('');

        const cashLinesHtml = (typeof sale.amount_received === 'number') ? `
            <div class="flex justify-between mt-1">
                <span>Recibido:</span>
                <span>${currencySymbol}${sale.amount_received.toFixed(2)}</span>
            </div>
            <div class="flex justify-between">
                <span>Cambio:</span>
                <span>${currencySymbol}${sale.change.toFixed(2)}</span>
            </div>
        ` : '';

        // Direccion/telefono/RFC son opcionales: el negocio decide en
        // Configuracion cuales imprimir en el ticket.
        const businessLinesHtml = [businessAddress, businessPhone, businessTaxId ? `RFC: ${businessTaxId}` : null]
            .filter(Boolean)
            .map(line => `<p>${escapeHtml(line)}</p>`)
            .join('');

        // Una venta cobrada sin internet no tiene folio real todavia (el id
        // lo asigna el servidor al sincronizar): se imprime el folio
        // provisional con una nota, para que quede claro que ese numero es
        // temporal si el cliente necesita reclamar algo con el ticket.
        const offlineNoteHtml = sale.offline ? `
            <div class="text-center font-bold mt-1">*** SIN CONEXION ***</div>
            <div class="text-center text-[10px]">Folio provisional, se enviará al reconectar</div>
        ` : '';

        return `
            <div class="text-center mb-2">
                <p class="font-bold text-sm">${escapeHtml(businessName)}</p>
                ${businessLinesHtml}
                <p>${escapeHtml(sale.branch)}</p>
            </div>
            <div class="border-t border-dashed border-slate-400 my-2"></div>
            <div>Ticket: #${sale.id}</div>
            <div>Fecha: ${sale.date}</div>
            <div>Cajero: ${escapeHtml(sale.cashier)}</div>
            ${offlineNoteHtml}
            <div class="border-t border-dashed border-slate-400 my-2"></div>
            ${itemsHtml}
            <div class="border-t border-dashed border-slate-400 my-2"></div>
            <div class="flex justify-between">
                <span>Subtotal:</span>
                <span>${currencySymbol}${sale.subtotal.toFixed(2)}</span>
            </div>
            <div class="flex justify-between font-bold text-sm">
                <span>Total:</span>
                <span>${currencySymbol}${sale.total.toFixed(2)}</span>
            </div>
            <div class="flex justify-between mt-1">
                <span>Pago:</span>
                <span>${paymentMethodLabels[sale.payment_method] || sale.payment_method}</span>
            </div>
            ${(sale.payments || []).map(payment => `<div class="flex justify-between"><span>${paymentMethodLabels[payment.method]}:</span><span>${currencySymbol}${Number(payment.amount).toFixed(2)}</span></div>`).join('')}
            ${cashLinesHtml}
            <div class="border-t border-dashed border-slate-400 my-2"></div>
            <p class="text-center mt-2">${escapeHtml(ticketFooter)}</p>
        `;
    }

    function openTicketModal(sale) {
        ticketContent.innerHTML = buildTicketHtml(sale);
        paymentMethodSelect.value = 'efectivo';
        mixedCardAmount.value = '';
        mixedTransferAmount.value = '';
        toggleCashSection();
        if (!ticketModal.open) ticketModal.showModal();
    }

    function closeTicketModal() {
        ticketModal.close();
    }

    document.getElementById('closeTicketModalBtn').addEventListener('click', closeTicketModal);
    document.getElementById('closeTicketBtn').addEventListener('click', closeTicketModal);
    document.getElementById('printTicketBtn').addEventListener('click', () => printTicket(ticketContent.innerHTML));
    ticketModal.addEventListener('click', (e) => {
        if (e.target === ticketModal) closeTicketModal();
    });
    ticketModal.addEventListener('close', () => {
        if (desktopPos.matches) searchInput.focus();
        else document.getElementById('cartHeading').focus();
    });

    // Atajos de teclado
    document.addEventListener('keydown', function(e) {
        if (e.defaultPrevented || document.querySelector('dialog[open]') || document.getElementById('sidebar').contains(e.target)) return;
        // F2: Focus en buscador
        if (e.key === 'F2') {
            e.preventDefault();
            searchInput.focus();
            searchInput.select();
        }

        // F9: Cobrar
        if (e.key === 'F9') {
            e.preventDefault();
            if (!document.getElementById('checkoutBtn').disabled) {
                processCheckout();
            }
        }

        if (e.key === 'Escape' && cart.items.length > 0) {
            ConfirmModal.show({
                title: 'Cancelar venta',
                message: '¿Cancelar la venta actual? Se perderán los productos capturados.',
                confirmText: 'Cancelar venta',
                cancelText: 'Seguir vendiendo',
                onConfirm: () => {
                    cart.empty();
                    showToast('Venta cancelada', 'info');
                },
            });
        }
    });

    // Toast notifications
    function showToast(message, type = 'info') {
        const container = document.getElementById('toastContainer');
        const colors = {
            success: 'bg-emerald-600',
            error: 'bg-red-600',
            info: 'bg-cyan-600',
            warning: 'bg-amber-600',
        };
        const icons = {
            success: 'bi-check-circle',
            error: 'bi-exclamation-circle',
            info: 'bi-info-circle',
            warning: 'bi-exclamation-triangle',
        };

        const toast = document.createElement('div');
        toast.className = `${colors[type]} text-white px-4 py-3 rounded-lg shadow-lg motion-safe:transition-opacity duration-300`;
        toast.innerHTML = `
            <div class="flex items-center gap-2">
                <i class="bi ${icons[type]}"></i>
                <span>${message}</span>
            </div>
        `;

        container.appendChild(toast);

        // Remove after 3s
        setTimeout(() => {
            toast.classList.add('opacity-0');
            setTimeout(() => toast.remove(), 300);
        }, 3000);
    }

    window.showToast = showToast;
});
</script>
@endsection
