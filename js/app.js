const API_BASE = (() => {
    const path = window.location.pathname;
    if (path.includes('/admin/') || path.endsWith('/admin')) {
        return '../';
    }
    return './';
})();

const API = {
    productos: API_BASE + 'api/productos.php',
    clientes: API_BASE + 'api/clientes.php',
    ventas: API_BASE + 'api/ventas.php',
    stats: API_BASE + 'api/stats.php',
    caja: API_BASE + 'api/caja.php',
    login: API_BASE + 'api/login.php'
};

(function() {
    const path = window.location.pathname;
    if (path.includes('/admin/') && !path.includes('login.html') && !path.endsWith('/admin')) {
        if (!localStorage.getItem('admin_token')) {
            window.location.href = 'login.html';
        }
    }
})();

function checkAuth() {
    return localStorage.getItem('admin_token') !== null;
}

function doLogin(password) {
    return apiCall(API.login, {
        method: 'POST',
        body: JSON.stringify({ password: password })
    }).then(data => {
        if (data.token) {
            localStorage.setItem('admin_token', data.token);
            return true;
        }
        return false;
    });
}

function logout() {
    localStorage.removeItem('admin_token');
    window.location.href = 'login.html';
}

function requireAuth() {
    if (!checkAuth()) {
        window.location.href = 'login.html';
        return false;
    }
    return true;
}

function formatMoney(amount) {
    return new Intl.NumberFormat('es-AR', {
        style: 'currency',
        currency: 'ARS'
    }).format(amount);
}

function formatDate(date) {
    return new Date(date).toLocaleDateString('es-AR');
}

function showToast(message, type = 'success') {
    const toast = document.createElement('div');
    toast.className = `toast ${type}`;
    toast.textContent = message;
    document.body.appendChild(toast);
    setTimeout(() => toast.remove(), 3000);
}

async function apiCall(url, options = {}) {
    try {
        const response = await fetch(url, {
            headers: { 'Content-Type': 'application/json' },
            ...options
        });
        const data = await response.json();
        if (!response.ok) {
            throw new Error(data.error || 'Error en la solicitud');
        }
        return data;
    } catch (error) {
        showToast(error.message, 'error');
        throw error;
    }
}

async function loadProductos(search = '') {
    const url = search ? `${API.productos}?search=${encodeURIComponent(search)}` : API.productos;
    return apiCall(url);
}

async function loadProductoByCode(codigo) {
    return apiCall(`${API.productos}?codigo=${encodeURIComponent(codigo)}`);
}

async function saveProducto(producto) {
    const method = producto.id ? 'PUT' : 'POST';
    const url = producto.id ? `${API.productos}?id=${producto.id}` : API.productos;
    return apiCall(url, {
        method,
        body: JSON.stringify(producto)
    });
}

async function deleteProducto(id) {
    return apiCall(`${API.productos}?id=${id}`, { method: 'DELETE' });
}

async function loadClientes(condeuda = false) {
    const url = condeuda ? `${API.clientes}?action=condeuda` : `${API.clientes}?action=todos`;
    return apiCall(url);
}

async function saveCliente(cliente) {
    const method = cliente.id ? 'PUT' : 'POST';
    const url = cliente.id ? `${API.clientes}?id=${cliente.id}` : API.clientes;
    return apiCall(url, {
        method,
        body: JSON.stringify(cliente)
    });
}

async function deleteCliente(id) {
    return apiCall(`${API.clientes}?id=${id}`, { method: 'DELETE' });
}

async function pagarDeudaCliente(clienteId, monto) {
    return apiCall(`${API.clientes}?action=pagar&id=${clienteId}&monto=${monto}`, {
        method: 'POST'
    });
}

async function loadVentas(fecha) {
    return apiCall(`${API.ventas}?fecha=${fecha}`);
}

async function saveVenta(venta) {
    console.log('Enviando venta:', venta);
    const result = await apiCall(API.ventas, {
        method: 'POST',
        body: JSON.stringify(venta)
    });
    console.log('Venta result:', result);
    return result;
}

async function pagarVenta(ventaId, monto) {
    return apiCall(`${API.ventas}?action=pagar&idVenta=${ventaId}&monto=${monto}`, {
        method: 'PUT'
    });
}

async function loadStats(tipo = 'dia', fecha = null) {
    let url = `${API.stats}?tipo=${tipo}`;
    if (fecha) url += `&fecha=${fecha}`;
    return apiCall(url);
}

async function loadAnotados(fecha) {
    return apiCall(`${API.stats}?tipo=anotados&fecha=${fecha}`);
}

class Carrito {
    constructor() {
        this.items = [];
        this.pagos = [];
        this.cliente = null;
    }

    agregar(producto, cantidad = 1) {
        const existente = this.items.find(i => i.id === producto.id);
        if (existente) {
            existente.cantidad += cantidad;
            existente.total = existente.cantidad * existente.precio;
        } else {
            this.items.push({
                id: producto.id,
                nombre: producto.nombre,
                precio: producto.precio,
                cantidad: cantidad,
                total: producto.precio * cantidad
            });
        }
        this.actualizarUI();
    }

    actualizarCantidad(id, cantidad) {
        const item = this.items.find(i => i.id === id);
        if (item) {
            if (cantidad <= 0) {
                this.eliminar(id);
            } else {
                item.cantidad = cantidad;
                item.total = item.cantidad * item.precio;
            }
        }
        this.actualizarUI();
    }

    eliminar(id) {
        this.items = this.items.filter(i => i.id !== id);
        this.actualizarUI();
    }

    getTotal() {
        return this.items.reduce((sum, item) => sum + item.total, 0);
    }

    setPagos(pagos) {
        this.pagos = pagos;
    }

    setCliente(cliente) {
        this.cliente = cliente;
    }

    vaciar() {
        this.items = [];
        this.pagos = [];
        this.cliente = null;
        this.actualizarUI();
    }

    actualizarUI() {
        const callback = window.carritoActualizado;
        if (callback) callback(this);
    }
}

class POS {
    constructor() {
        this.carrito = new Carrito();
        this.productos = [];
        this.clientes = [];
        this.init();
    }

    async init() {
        await this.cargarProductos();
        await this.cargarClientes();
        this.setupEventos();
    }

    async cargarProductos() {
        this.productos = await loadProductos();
        this.renderProductos(this.productos);
    }

    async cargarClientes() {
        this.clientes = await loadClientes();
    }

    setupEventos() {
        const searchInput = document.getElementById('search-producto');
        if (searchInput) {
            searchInput.addEventListener('input', (e) => this.buscar(e.target.value));
        }

        const barcodeInput = document.getElementById('barcode-scanner');
        if (barcodeInput) {
            barcodeInput.addEventListener('keypress', (e) => {
                if (e.key === 'Enter') {
                    this.buscarPorCodigo(e.target.value);
                    e.target.value = '';
                }
            });
        }
    }

    buscar(query) {
        if (!query) {
            this.renderProductos(this.productos);
            return;
        }
        const filtrados = this.productos.filter(p => 
            p.nombre.toLowerCase().includes(query.toLowerCase()) ||
            (p.codigo && p.codigo.includes(query))
        );
        this.renderProductos(filtrados);
    }

    async buscarPorCodigo(codigo) {
        try {
            const producto = await loadProductoByCode(codigo);
            if (producto && producto.id) {
                this.carrito.agregar(producto);
            } else {
                showToast('Producto no encontrado', 'error');
            }
        } catch {
            showToast('Producto no encontrado', 'error');
        }
    }

    renderProductos(productos) {
        const grid = document.getElementById('productos-grid');
        if (!grid) return;

        grid.innerHTML = productos.map(p => {
            const lowStock = p.stock <= p.stockminimo;
            const expired = p.vencimiento && new Date(p.vencimiento) < new Date();
            let clases = 'producto-card';
            if (lowStock) clases += ' low-stock';
            if (expired) clases += ' expired';

            return `
                <div class="${clases}" onclick="pos.agregarALCarrito(${p.id})">
                    <div class="nombre">${p.nombre}</div>
                    <div class="precio">${formatMoney(p.precio)}</div>
                    <div class="stock">Stock: ${p.stock}</div>
                </div>
            `;
        }).join('');
    }

    agregarALCarrito(id) {
        const producto = this.productos.find(p => p.id === id);
        if (producto) {
            if (producto.stock > 0) {
                this.carrito.agregar(producto);
            } else {
                showToast('Sin stock', 'error');
            }
        }
    }

    mostrarCarrito() {
        const itemsDiv = document.getElementById('carrito-items');
        const totalDiv = document.getElementById('carrito-total-monto');
        
        if (itemsDiv) {
            if (this.carrito.items.length === 0) {
                itemsDiv.innerHTML = '<div class="empty-state"><p>Agregue productos</p></div>';
            } else {
                itemsDiv.innerHTML = this.carrito.items.map(item => `
                    <div class="carrito-item">
                        <div class="info">
                            <div class="nombre">${item.nombre}</div>
                            <div class="precio">${formatMoney(item.precio)} c/u</div>
                        </div>
                        <div class="cantidad">
                            <button onclick="pos.carrito.actualizarCantidad(${item.id}, ${item.cantidad - 1})">-</button>
                            <span>${item.cantidad}</span>
                            <button onclick="pos.carrito.actualizarCantidad(${item.id}, ${item.cantidad + 1})">+</button>
                        </div>
                        <div class="subtotal">${formatMoney(item.total)}</div>
                        <button onclick="pos.carrito.eliminar(${item.id})" style="background:#dc3545;color:#fff;border:none;padding:5px 10px;border-radius:4px;cursor:pointer;margin-left:5px;">×</button>
                    </div>
                `).join('');
            }
        }

        if (totalDiv) {
            totalDiv.textContent = formatMoney(this.carrito.getTotal());
        }
    }

    async finalizarVenta(pagos) {
        if (this.carrito.items.length === 0) {
            showToast('Carrito vacío', 'error');
            return;
        }

        const tieneAnotado = pagos.some(p => p.forma === 'anotado');
        if (tieneAnotado && !this.carrito.cliente) {
            showToast('Seleccione cliente para pago anotado', 'error');
            return;
        }

        const venta = {
            items: this.carrito.items,
            pagos: pagos
        };

        const result = await saveVenta(venta);
        showToast('Venta registrada');
        this.carrito.vaciar();
        await this.cargarProductos();
    }
}

const pos = new POS();
window.carritoActualizado = () => pos.mostrarCarrito();

async function initPOS() {
    pos.mostrarCarrito();
}

async function initAdmin() {
    await loadDashboard();
    await initCharts();
}

async function loadDashboard() {
    try {
        const stats = await loadStats('dia');
        
        document.getElementById('stat-ventas-hoy') && (document.getElementById('stat-ventas-hoy').textContent = formatMoney(stats.ventas_total));
        document.getElementById('stat-efectivo') && (document.getElementById('stat-efectivo').textContent = formatMoney(stats.ventas_efectivo));
        document.getElementById('stat-tarjeta') && (document.getElementById('stat-tarjeta').textContent = formatMoney(stats.ventas_tarjeta));
        document.getElementById('stat-transferencia') && (document.getElementById('stat-transferencia').textContent = formatMoney(stats.ventas_transferencia));
        document.getElementById('stat-anotado') && (document.getElementById('stat-anotado').textContent = formatMoney(stats.ventas_anotado));
        document.getElementById('stat-anotadopagado') && (document.getElementById('stat-anotadopagado').textContent = formatMoney(stats.ventas_anotadopagado));
        document.getElementById('stat-productos') && (document.getElementById('stat-productos').textContent = stats.productos_total);
        document.getElementById('stat-stock-bajo') && (document.getElementById('stat-stock-bajo').textContent = stats.productos_stock_bajo);
        document.getElementById('stat-clientes') && (document.getElementById('stat-clientes').textContent = stats.clientes_con_deuda);
        document.getElementById('stat-deuda') && (document.getElementById('stat-deuda').textContent = formatMoney(stats.deuda_total));
        document.getElementById('stat-cantidad-ventas') && (document.getElementById('stat-cantidad-ventas').textContent = stats.cantidad_ventas);

    } catch (error) {
        console.error('Error cargando dashboard:', error);
    }
}

let charts = {};

async function initCharts() {
    await Promise.all([loadChartDia(), loadChartMes(), loadChartProductos()]);
}

async function loadChartDia() {
    const stats = await loadStats('dia');
    const ctx = document.getElementById('chart-dia');
    if (!ctx) return;

    if (charts.dia) charts.dia.destroy();

    charts.dia = new Chart(ctx, {
        type: 'bar',
        data: {
            labels: ['Efectivo', 'Tarjeta', 'Transferencia', 'Anotado', 'Anotado Pagado'],
            datasets: [{
                label: 'Ventas de Hoy',
                data: [
                    stats.ventas_efectivo,
                    stats.ventas_tarjeta,
                    stats.ventas_transferencia,
                    stats.ventas_anotado,
                    stats.ventas_anotadopagado
                ],
                backgroundColor: ['#2c7744', '#17a2b8', '#ffc107', '#dc3545', '#28a745']
            }]
        },
        options: {
            responsive: true,
            plugins: {
                legend: { display: false }
            }
        }
    });
}

async function loadChartMes() {
    const stats = await loadStats('mes');
    const ctx = document.getElementById('chart-mes');
    if (!ctx) return;

    if (charts.mes) charts.mes.destroy();

    charts.mes = new Chart(ctx, {
        type: 'line',
        data: {
            labels: stats.dias,
            datasets: [{
                label: 'Ventas del Mes',
                data: stats.ventas,
                borderColor: '#2c7744',
                backgroundColor: 'rgba(44, 119, 68, 0.1)',
                fill: true,
                tension: 0.4
            }]
        },
        options: {
            responsive: true,
            plugins: {
                legend: { display: false }
            }
        }
    });
}

async function loadChartProductos() {
    const stats = await loadStats('productos');
    const ctx = document.getElementById('chart-productos');
    if (!ctx) return;

    if (charts.productos) charts.productos.destroy();

    charts.productos = new Chart(ctx, {
        type: 'doughnut',
        data: {
            labels: stats.labels,
            datasets: [{
                data: stats.cantidades,
                backgroundColor: [
                    '#2c7744', '#17a2b8', '#ffc107', '#dc3545', '#28a745',
                    '#6f42c1', '#20c997', '#e83e8c', '#6c757d', '#343a40'
                ]
            }]
        },
        options: {
            responsive: true,
            plugins: {
                legend: { position: 'bottom' }
            }
        }
    });
}

async function initProductos() {
    await cargarTablaProductos();
}

async function cargarTablaProductos(busqueda = '') {
    const productos = busqueda ? await loadProductos(busqueda) : await loadProductos();
    const tbody = document.getElementById('productos-tabla');
    if (!tbody) return;

    tbody.innerHTML = productos.map(p => {
        const bajoStock = p.stock <= p.stockminimo;
        const vence = p.vencimiento ? formatDate(p.vencimiento) : '-';
        
        return `
            <tr>
                <td>${p.id}</td>
                <td>${p.codigo}</td>
                <td>${p.nombre}</td>
                <td>${p.categoria}</td>
                <td>${formatMoney(p.precio)}</td>
                <td class="${bajoStock ? 'text-danger' : ''}">${p.stock}</td>
                <td>${vence}</td>
                <td>
                    <button class="btn btn-sm btn-primary" onclick="editarProducto(${p.id})">Editar</button>
                    <button class="btn btn-sm btn-danger" onclick="eliminarProducto(${p.id})">Eliminar</button>
                </td>
            </tr>
        `;
    }).join('');
}

async function editarProducto(id) {
    const productos = await loadProductos();
    const producto = productos.find(p => p.id === id);
    if (!producto) return;

    document.getElementById('producto-id').value = producto.id;
    document.getElementById('producto-codigo').value = producto.codigo;
    document.getElementById('producto-nombre').value = producto.nombre;
    document.getElementById('producto-precio').value = producto.precio;
    document.getElementById('producto-stock').value = producto.stock;
    document.getElementById('producto-stockminimo').value = producto.stockminimo;
    document.getElementById('producto-vencimiento').value = producto.vencimiento || '';
    document.getElementById('producto-categoria').value = producto.categoria;
    
    document.getElementById('modal-producto').classList.add('active');
}

async function guardarProducto() {
    const producto = {
        id: document.getElementById('producto-id').value || null,
        codigo: document.getElementById('producto-codigo').value,
        nombre: document.getElementById('producto-nombre').value,
        precio: parseFloat(document.getElementById('producto-precio').value),
        stock: parseInt(document.getElementById('producto-stock').value),
        stockminimo: parseInt(document.getElementById('producto-stockminimo').value),
        vencimiento: document.getElementById('producto-vencimiento').value || null,
        categoria: document.getElementById('producto-categoria').value
    };

    await saveProducto(producto);
    showToast('Producto guardado');
    cerrarModal('modal-producto');
    await cargarTablaProductos();
}

async function eliminarProducto(id) {
    if (!confirm('¿Eliminar producto?')) return;
    await deleteProducto(id);
    showToast('Producto eliminado');
    await cargarTablaProductos();
}

async function initClientes() {
    await cargarTablaClientes();
}

async function cargarTablaClientes(condeuda = false) {
    const clientes = await loadClientes(condeuda);
    const tbody = document.getElementById('clientes-tabla');
    if (!tbody) return;

    tbody.innerHTML = clientes.map(c => {
        const tieneDeuda = c.deudaactual > 0;
        return `
            <tr>
                <td>${c.id}</td>
                <td>${c.nombre}</td>
                <td>${c.telefono}</td>
                <td>${c.direccion}</td>
                <td class="${tieneDeuda ? 'text-danger' : ''}">${formatMoney(c.deudaactual)}</td>
                <td>${formatMoney(c.credito)}</td>
                <td>
                    <button class="btn btn-sm btn-primary" onclick="editarCliente(${c.id})">Editar</button>
                    <button class="btn btn-sm btn-success" onclick="pagarDeuda(${c.id})">Pagar</button>
                    <button class="btn btn-sm btn-danger" onclick="eliminarCliente(${c.id})">Eliminar</button>
                </td>
            </tr>
        `;
    }).join('');
}

async function editarCliente(id) {
    const clientes = await loadClientes();
    const cliente = clientes.find(c => c.id === id);
    if (!cliente) return;

    document.getElementById('cliente-id').value = cliente.id;
    document.getElementById('cliente-nombre').value = cliente.nombre;
    document.getElementById('cliente-telefono').value = cliente.telefono;
    document.getElementById('cliente-direccion').value = cliente.direccion;
    document.getElementById('cliente-credito').value = cliente.credito;
    
    document.getElementById('modal-cliente').classList.add('active');
}

async function guardarCliente() {
    const cliente = {
        id: document.getElementById('cliente-id').value || null,
        nombre: document.getElementById('cliente-nombre').value,
        telefono: document.getElementById('cliente-telefono').value,
        direccion: document.getElementById('cliente-direccion').value,
        credito: parseFloat(document.getElementById('cliente-credito').value)
    };

    await saveCliente(cliente);
    showToast('Cliente guardado');
    cerrarModal('modal-cliente');
    await cargarTablaClientes();
}

async function pagarDeuda(id) {
    const monto = prompt('Monto a pagar:');
    if (!monto) return;
    
    await pagarDeudaCliente(id, parseFloat(monto));
    showToast('Deuda pagada');
    await cargarTablaClientes();
}

async function eliminarCliente(id) {
    if (!confirm('¿Eliminar cliente?')) return;
    await deleteCliente(id);
    showToast('Cliente eliminado');
    await cargarTablaClientes();
}

async function initVentas() {
    const fecha = document.getElementById('fecha-ventas')?.value || new Date().toISOString().split('T')[0];
    await cargarVentas(fecha);
    await cargarAnotadosFiltro(fecha);
}

async function cargarVentas(fecha) {
    const data = await loadVentas(fecha);
    const tbody = document.getElementById('ventas-tabla');
    if (!tbody) return;

    tbody.innerHTML = data.ventas.map(v => `
        <tr>
            <td>${v.id}</td>
            <td>${v.hora}</td>
            <td>${v.items.length} items</td>
            <td>${formatMoney(v.total)}</td>
            <td>${v.pagos.map(p => p.forma).join(', ')}</td>
            <td><span class="badge badge-${v.estado === 'completa' ? 'success' : 'warning'}">${v.estado}</span></td>
        </tr>
    `).join('');

    document.getElementById('resumen-dia') && (document.getElementById('resumen-dia').textContent = formatMoney(data.resumen.total));
}

async function cargarAnotadosFiltro(fecha) {
    const data = await loadAnotados(fecha);
    const pendientesDiv = document.getElementById('anotados-pendientes');
    const pagadosDiv = document.getElementById('anotados-pagados');

    if (pendientesDiv) {
        pendientesDiv.innerHTML = data.pendientes.map(a => `
            <tr>
                <td>${a.ventaid}</td>
                <td>${a.hora}</td>
                <td>${a.nombreCliente}</td>
                <td>${formatMoney(a.monto)}</td>
            </tr>
        `).join('') || '<tr><td colspan="4">No hay anotados pendientes</td></tr>';
    }

    if (pagadosDiv) {
        pagadosDiv.innerHTML = data.pagados.map(a => `
            <tr>
                <td>${a.ventaid}</td>
                <td>${a.hora}</td>
                <td>${formatMoney(a.monto)}</td>
            </tr>
        `).join('') || '<tr><td colspan="3">No hay anotados pagados</td></tr>';
    }
}

function cerrarModal(id) {
    document.getElementById(id)?.classList.remove('active');
}

function nuevoProducto() {
    document.getElementById('producto-id').value = '';
    document.getElementById('producto-codigo').value = '';
    document.getElementById('producto-nombre').value = '';
    document.getElementById('producto-precio').value = '';
    document.getElementById('producto-stock').value = '';
    document.getElementById('producto-stockminimo').value = '';
    document.getElementById('producto-vencimiento').value = '';
    document.getElementById('producto-categoria').value = '';
    document.getElementById('modal-producto').classList.add('active');
}

function nuevoCliente() {
    document.getElementById('cliente-id').value = '';
    document.getElementById('cliente-nombre').value = '';
    document.getElementById('cliente-telefono').value = '';
    document.getElementById('cliente-direccion').value = '';
    document.getElementById('cliente-credito').value = '';
    document.getElementById('modal-cliente').classList.add('active');
}

function filtrarClientesConDeuda() {
    cargarTablaClientes(true);
}

function filtrarClientesTodos() {
    cargarTablaClientes(false);
}

window.editarProducto = editarProducto;
window.eliminarProducto = eliminarProducto;
window.guardarProducto = guardarProducto;
window.nuevoProducto = nuevoProducto;
window.editarCliente = editarCliente;
window.eliminarCliente = eliminarCliente;
window.guardarCliente = guardarCliente;
window.nuevoCliente = nuevoCliente;
window.pagarDeuda = pagarDeuda;
window.cerrarModal = cerrarModal;
window.filtrarClientesConDeuda = filtrarClientesConDeuda;
window.filtrarClientesTodos = filtrarClientesTodos;
window.loadStats = loadStats;
window.loadAnotados = loadAnotados;
window.loadProductos = loadProductos;
window.loadClientes = loadClientes;
window.loadVentas = loadVentas;
window.formatMoney = formatMoney;
window.formatDate = formatDate;
window.checkAuth = checkAuth;
window.doLogin = doLogin;
window.logout = logout;
window.apiCall = apiCall;
window.pos = pos;
window.showToast = showToast;
window.cargarClientes = loadClientes;
window.saveVenta = saveVenta;
window.saveProducto = saveProducto;
window.saveCliente = saveCliente;
window.deleteProducto = deleteProducto;
window.deleteCliente = deleteCliente;
window.pagarDeudaCliente = pagarDeudaCliente;
window.pagarVenta = pagarVenta;

window.abrirPago = function() {
    const total = pos.carrito.getTotal();
    if (total === 0) return;
    document.getElementById('monto-pagar').value = total;
    document.getElementById('modal-pago').classList.add('active');
    window.cargarClientesSelect();
};

window.cerrarModal = function(id) {
    document.getElementById(id).classList.remove('active');
};

window.seleccionarPago = function(forma) {
    window.formaPago = forma;
    document.querySelectorAll('.pago-opcion').forEach(el => el.classList.remove('active'));
    event.currentTarget.classList.add('active');
    document.getElementById('monto-efectivo-group').classList.toggle('hidden', forma !== 'efectivo');
    document.getElementById('cliente-anotado-group').classList.toggle('hidden', forma !== 'anotado');
};

window.cargarClientesSelect = async function() {
    const clientes = await window.loadClientes();
    const select = document.getElementById('cliente-select');
    if (!select) return;
    select.innerHTML = '<option value="">Seleccionar cliente...</option>';
    clientes.forEach(c => {
        select.innerHTML += `<option value="${c.id}">${c.nombre} - Deuda: $${c.deudaactual}</option>`;
    });
};

window.confirmarPago = async function() {
    const monto = parseFloat(document.getElementById('monto-pagar').value);
    let pagos = [];
    if (window.formaPago === 'anotado') {
        const clienteId = document.getElementById('cliente-select').value;
        if (!clienteId) {
            window.showToast('Seleccione cliente', 'error');
            return;
        }
        pagos.push({ forma: 'anotado', monto: monto, cliente: parseInt(clienteId) });
    } else {
        pagos.push({ forma: window.formaPago, monto: monto });
    }
    await pos.finalizarVenta(pagos);
    window.cerrarModal('modal-pago');
};

window.formaPago = 'efectivo';