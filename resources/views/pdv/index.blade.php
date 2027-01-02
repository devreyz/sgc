<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>PDV - {{ config('brand.name') }}</title>
    <link rel="preconnect" href="https://fonts.bunny.net">
    <link href="https://fonts.bunny.net/css?family=inter:400,500,600,700,800" rel="stylesheet" />
    <link rel="stylesheet" href="https://unpkg.com/@phosphor-icons/web@2.1.1/src/regular/style.css">
    <link rel="stylesheet" href="https://unpkg.com/@phosphor-icons/web@2.1.1/src/fill/style.css">
    <link rel="manifest" href="/manifest.json?v=campo">
    <meta name="theme-color" content="#173c2e">
    @vite(['resources/css/pdv.css', 'resources/js/campo-ui-controls.js'])
    @include('partials.campo-lume')
    <script defer src="{{ asset('assets/overlay-back.js') }}"></script>
@include('components.campo-public-theme')
</head>
<body>
    <div class="pdv-layout" id="pdvApp">
        <!-- HEADER -->
        <header class="pdv-header">
            <div class="pdv-brand">
                <span class="pdv-brand-mark" aria-hidden="true">
                    <x-sinorb compact variant="noturno" width="34" decorative />
                </span>
                <span class="pdv-brand-copy">
                    <strong>PDV de Vendas</strong>
                    <span>{{ config('brand.name') }} · Caixa</span>
                </span>
            </div>

            <div class="pdv-header-center">
                <div class="pdv-tabs" id="mainTabs" role="tablist" aria-label="Áreas do PDV">
                    <button class="pdv-tab-btn active tone-sale" type="button" onclick="switchTab('venda')" id="tabBtnVenda" role="tab" aria-selected="true" aria-controls="panelVenda" aria-label="Venda" title="Venda (F1)">
                        <i class="ph-fill ph-shopping-cart-simple"></i>
                        <span class="hide-sm">Venda</span>
                    </button>
                    <button class="pdv-tab-btn tone-credit" type="button" onclick="switchTab('fiado')" id="tabBtnFiado" role="tab" aria-selected="false" aria-controls="panelFiado" aria-label="A prazo" title="A prazo (F4)">
                        <i class="ph-fill ph-clock-counter-clockwise"></i>
                        <span class="hide-sm">A prazo</span>
                        <span class="pdv-tab-badge" id="fiadoBadge" hidden>0</span>
                    </button>
                    <button class="pdv-tab-btn tone-client" type="button" onclick="switchTab('clientes')" id="tabBtnClientes" role="tab" aria-selected="false" aria-controls="panelClientes" aria-label="Clientes" title="Clientes (F3)">
                        <i class="ph-fill ph-users-three"></i>
                        <span class="hide-sm">Clientes</span>
                    </button>
                    <button class="pdv-tab-btn tone-history" type="button" onclick="switchTab('historico')" id="tabBtnHistorico" role="tab" aria-selected="false" aria-controls="panelHistorico" aria-label="Histórico" title="Histórico (F6)">
                        <i class="ph-fill ph-receipt"></i>
                        <span class="hide-sm">Histórico</span>
                    </button>
                </div>

                <div class="pdv-stats-bar" id="statsBar">
                    <div class="stat-chip success">
                        <i class="ph ph-currency-circle-dollar"></i>
                        Hoje <span class="val" id="statTotal">R$ 0,00</span>
                    </div>
                    <div class="stat-chip">
                        <i class="ph ph-receipt"></i>
                        <span class="val" id="statCount">0</span> vendas
                    </div>
                    <div class="stat-chip warning">
                        <i class="ph ph-clock"></i>
                        A prazo <span class="val" id="statFiado">R$ 0,00</span>
                    </div>
                </div>
            </div>

            <div class="pdv-header-actions">

                <button class="header-icon-btn" type="button" onclick="openShortcutHelp()" aria-label="Atalhos do teclado" title="Atalhos do teclado (F10)">
                    <i class="ph ph-keyboard"></i>
                    <span>Atalhos</span>
                </button>
                <a href="{{ route('home') }}" class="nav-link" aria-label="Sair do PDV" title="Sair do PDV">
                    <i class="ph ph-sign-out"></i>
                    <span>Sair</span>
                </a>
            </div>
        </header>

        <!-- BODY: TAB PANELS -->
        <div class="tab-panels-shell">

        <!-- TAB: VENDA (PDV principal) -->
        <div class="tab-panel active" id="panelVenda">
            <div class="pdv-body" id="pdvSplit">
                <section class="pdv-main" aria-label="Produtos disponíveis">
                    <div class="search-section">
                        <div class="search-wrapper">
                            <i class="ph ph-magnifying-glass"></i>
                            <input
                                type="text"
                                class="search-input"
                                id="searchInput"
                                placeholder="Nome ou código" aria-label="Buscar por nome, código ou escanear código de barras"
                                autocomplete="off"
                            >
                            <span class="search-shortcut"><span class="key">F1</span> buscar</span>
                            <div class="search-results" id="searchResults"></div>
                        </div>

                        <div class="product-toolbar">

                            <label class="price-table-control" title="Tabela de preços usada nesta venda">
                                <span class="price-table-icon" aria-hidden="true"><i class="ph-fill ph-tag"></i></span>
                                <span class="price-table-copy">
                                    <small>Tabela de preços</small>
                                    <select id="priceTableSelect" onchange="changePriceTable(this.value)" aria-label="Tabela de preços">
                        @if ($defaultPdvPriceTable)
                            @foreach ($pdvPriceTables as $priceTable)
                                <option value="{{ $priceTable->id }}" @selected($priceTable->id === $defaultPdvPriceTable->id)>{{ $priceTable->name }}{{ $priceTable->is_pdv_default ? ' (padrão)' : '' }}</option>
                            @endforeach
                        @else
                            <option value="">Configure uma tabela padrão</option>
                        @endif
                                    </select>
                                </span>
                            </label>
                            <span class="scan-status">
                                <i class="ph ph-barcode"></i>
                                Leitor pronto
                            </span>
                            <span class="product-counter">
                                <i class="ph ph-package"></i>
                                <strong id="productCount">0</strong> produtos
                            </span>
                        </div>
                    </div>

                    <div class="product-table-shell">
                        <div class="product-table-head" aria-hidden="true">
                            <span>Produto</span>
                            <span>Unidade</span>
                            <span>Estoque</span>
                            <span>Preço</span>
                            <span>Ação</span>
                        </div>

                        <div class="products-area" id="productsArea">
                            <div class="products-grid" id="productsGrid" role="listbox" aria-label="Lista de produtos">
                                <div class="products-empty">
                                    <div>
                                        <i class="ph ph-spinner-gap"></i>
                                        Carregando produtos…
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="shortcut-strip" aria-label="Ações e atalhos rápidos">
                        <button class="shortcut-item tone-blue" type="button" onclick="document.getElementById('searchInput')?.focus()" aria-label="Buscar produto" title="Buscar produto (F1)">
                            <i class="ph ph-magnifying-glass"></i><span>Buscar</span><span class="key">F1</span>
                        </button>
                        <button class="shortcut-item tone-green" type="button" onclick="openPayment()" aria-label="Finalizar pagamento" title="Finalizar pagamento (F2)">
                            <i class="ph ph-credit-card"></i><span>Pagamento</span><span class="key">F2</span>
                        </button>
                        <button class="shortcut-item tone-cyan" type="button" onclick="switchTab('clientes')" aria-label="Clientes" title="Clientes (F3)">
                            <i class="ph ph-users-three"></i><span>Clientes</span><span class="key">F3</span>
                        </button>
                        <button class="shortcut-item tone-amber" type="button" onclick="switchTab('fiado')" aria-label="Vendas a prazo" title="Vendas a prazo (F4)">
                            <i class="ph ph-clock-counter-clockwise"></i><span>A prazo</span><span class="key">F4</span>
                        </button>
                        <button class="shortcut-item tone-purple" type="button" onclick="switchTab('historico')" aria-label="Histórico" title="Histórico (F6)">
                            <i class="ph ph-receipt"></i><span>Histórico</span><span class="key">F6</span>
                        </button>
                        <button class="shortcut-item tone-amber" type="button" onclick="focusDiscount()" aria-label="Desconto" title="Desconto (F7)">
                            <i class="ph ph-percent"></i><span>Desconto</span><span class="key">F7</span>
                        </button>
                        <button class="shortcut-item tone-red" type="button" onclick="clearCart()" aria-label="Limpar carrinho" title="Limpar carrinho (Ctrl+Delete)">
                            <i class="ph ph-trash"></i><span>Limpar</span><span class="key">Ctrl+Del</span>
                        </button>
                        <button class="shortcut-item tone-neutral" type="button" onclick="openShortcutHelp()" aria-label="Ver todos os atalhos" title="Ver todos os atalhos (F10)">
                            <i class="ph ph-keyboard"></i><span>Atalhos</span><span class="key">F10</span>
                        </button>
                    </div>
                </section>

                <div
                    class="panel-resizer"
                    id="panelResizer"
                    role="separator"
                    aria-label="Redimensionar painel do carrinho"
                    aria-orientation="vertical"
                    tabindex="0"
                    title="Arraste para redimensionar. Clique duas vezes para restaurar."
                ></div>

                <aside class="cart-panel" id="cartPanel" aria-label="Carrinho da venda">
                    <div class="cart-header">
                        <div class="cart-title">
                            <span class="cart-title-icon" aria-hidden="true"><i class="ph-fill ph-shopping-cart-simple"></i></span>
                            <span class="cart-title-copy">
                                <strong>Venda atual</strong>
                                <small>Itens selecionados</small>
                            </span>
                            <span class="cart-count" id="cartCount">0</span>
                        </div>

                        <div class="cart-header-tools">
                            <button class="icon-btn" type="button" onclick="clearCart()" title="Limpar carrinho (Ctrl+Delete)">
                                <i class="ph ph-trash"></i>
                            </button>
                            <button class="modal-close" type="button" onclick="closeCart()" hidden id="cartCloseBtn" aria-label="Fechar carrinho" title="Fechar">
                                <i class="ph ph-x"></i>
                            </button>
                        </div>
                    </div>

                    <div class="cart-items" id="cartItems">
                        <div class="cart-empty" id="cartEmpty">
                            <i class="ph ph-shopping-cart-simple"></i>
                            <p>Busque um produto e pressione Enter para iniciar a venda.</p>
                        </div>
                    </div>

                    <div id="discountSection" hidden>
                        <div class="discount-row">
                            <span>Desconto</span>
                            <input type="number" class="discount-input" id="discountInput" value="0" min="0" step="0.01" oninput="updateTotals()">
                            <button class="discount-type-btn active" type="button" id="discountTypeR" onclick="setDiscountType('value')">R$</button>
                            <button class="discount-type-btn" type="button" id="discountTypeP" onclick="setDiscountType('percent')">%</button>
                        </div>
                    </div>

                    <div class="cart-footer" id="cartFooter">
                        <div class="cart-totals">
                            <div class="total-row">
                                <span>Subtotal</span>
                                <span id="subtotalDisplay">R$ 0,00</span>
                            </div>
                            <div class="total-row" id="discountDisplay" hidden>
                                <span>Desconto</span>
                                <span class="discount" id="discountValueDisplay">- R$ 0,00</span>
                            </div>
                            <div class="total-row grand">
                                <span>Total</span>
                                <span id="totalDisplay">R$ 0,00</span>
                            </div>
                        </div>

                        <div class="cart-actions">
                            <button class="btn-pdv btn-clear" type="button" onclick="clearCart()" title="Limpar carrinho">
                                <i class="ph ph-trash"></i>
                            </button>
                            <button class="btn-pdv btn-pay" type="button" id="btnPay" onclick="openPayment()" disabled>
                                <i class="ph ph-credit-card"></i>
                                Pagamento <span class="key">F2</span>
                            </button>
                        </div>
                    </div>
                </aside>
            </div>

            <button class="cart-fab" id="cartFab" type="button" onclick="openCart()">
                <i class="ph ph-shopping-cart-simple"></i>
                Ver carrinho
                <span class="cart-fab-count" id="cartFabCount">0</span>
            </button>
        </div><!-- /tab-panel#panelVenda -->

        <!-- TAB: FIADO -->
        <div class="tab-panel" id="panelFiado">
            <div class="panel-searchbar">
                    <i class="ph ph-magnifying-glass"></i>
                <input type="text" id="fiadoSearch" placeholder="Buscar por cliente ou código..." oninput="filterFiado(this.value)">
                <select id="fiadoFilter" aria-label="Situação do fiado" onchange="filterFiado(document.getElementById('fiadoSearch').value)">
                    <option value="">Todos</option>
                    <option value="pending">Pendentes</option>
                    <option value="overdue">Vencidos</option>
                    <option value="paid">Quitados</option>
                </select>
            </div>
            <div class="tab-panel-scroll" id="fiadoList">
                <div class="pdv-empty" id="fiadoLoading">
                    <i class="ph ph-spinner-gap"></i> Carregando…
                </div>
            </div>
        </div>

        <!-- TAB: CLIENTES -->
        <div class="tab-panel" id="panelClientes">
            <div class="panel-searchbar">
                <i class="ph ph-magnifying-glass"></i>
                <input type="text" id="clienteSearch" placeholder="Buscar cliente por nome, CPF ou telefone..." oninput="filterClientes(this.value)">
                <button class="btn-sm primary" onclick="openNewCustomerDirect()">
                    <i class="ph ph-plus"></i>
                    Novo
                </button>
            </div>
            <div class="tab-panel-scroll" id="clienteList">
                <div class="pdv-empty"><i class="ph ph-spinner-gap"></i> Carregando…</div>
            </div>
        </div>

        <!-- TAB: HISTÓRICO -->
        <div class="tab-panel" id="panelHistorico">
            <div class="panel-searchbar">
                <i class="ph ph-magnifying-glass"></i>
                <input type="text" id="histSearch" placeholder="Buscar nesta página por código ou cliente..." oninput="filterHistorico()">
                <input type="date" id="histDate" aria-label="Data da venda" onchange="filterHistorico()">
                <select id="histStatus" aria-label="Situação da venda" onchange="filterHistorico()">
                    <option value="">Todos</option>
                    <option value="completed">Concluídas</option>
                    <option value="cancelled">Canceladas</option>
                </select>
                <button class="btn-sm" onclick="loadHistorico(true)">
                    <i class="ph ph-arrows-clockwise"></i>
                    Atualizar
                </button>
            </div>
            <div class="tab-panel-scroll" id="historicoList">
                <div class="pdv-empty"><i class="ph ph-spinner-gap"></i> Carregando…</div>
            </div>
            <div id="histPagination" class="pdv-pagination"></div>
        </div>

        </div><!-- /tab panels wrapper -->
    </div>

    <!-- SHORTCUT HELP MODAL -->
    <div class="modal-overlay" id="shortcutModal">
        <div class="modal shortcut-modal" role="dialog" aria-modal="true" aria-labelledby="shortcutModalTitle">
            <div class="modal-header">
                <div>
                    <h2 id="shortcutModalTitle"><i class="ph-fill ph-keyboard"></i> Atalhos do PDV</h2>
                    <div class="pdv-muted">Operação mais rápida pelo teclado</div>
                </div>
                <button class="modal-close" type="button" onclick="closeShortcutHelp()" aria-label="Fechar">
                    <i class="ph ph-x"></i>
                </button>
            </div>

            <div class="modal-body">
                <div class="shortcut-grid">
                    <div class="shortcut-help-item">
                        <div class="shortcut-help-keys"><span class="key">F1</span></div>
                        <div><strong>Buscar produto</strong><span>Leva o foco para a pesquisa.</span></div>
                    </div>
                    <div class="shortcut-help-item">
                        <div class="shortcut-help-keys"><span class="key">↑</span><span class="key">↓</span></div>
                        <div><strong>Navegar</strong><span>Move a seleção na lista.</span></div>
                    </div>
                    <div class="shortcut-help-item">
                        <div class="shortcut-help-keys"><span class="key">Enter</span></div>
                        <div><strong>Adicionar</strong><span>Inclui o produto selecionado.</span></div>
                    </div>
                    <div class="shortcut-help-item">
                        <div class="shortcut-help-keys"><span class="key">F2</span></div>
                        <div><strong>Pagamento</strong><span>Abre a finalização da venda.</span></div>
                    </div>
                    <div class="shortcut-help-item">
                        <div class="shortcut-help-keys"><span class="key">F3</span></div>
                        <div><strong>Clientes</strong><span>Abre o cadastro e consulta.</span></div>
                    </div>
                    <div class="shortcut-help-item">
                        <div class="shortcut-help-keys"><span class="key">F4</span></div>
                        <div><strong>A prazo</strong><span>Abre vendas pendentes.</span></div>
                    </div>
                    <div class="shortcut-help-item">
                        <div class="shortcut-help-keys"><span class="key">F6</span></div>
                        <div><strong>Histórico</strong><span>Consulta vendas anteriores.</span></div>
                    </div>
                    <div class="shortcut-help-item">
                        <div class="shortcut-help-keys"><span class="key">F7</span></div>
                        <div><strong>Desconto</strong><span>Foca o campo de desconto.</span></div>
                    </div>
                    <div class="shortcut-help-item">
                        <div class="shortcut-help-keys"><span class="key">Ctrl</span><span class="key">Del</span></div>
                        <div><strong>Limpar carrinho</strong><span>Remove todos os itens.</span></div>
                    </div>
                    <div class="shortcut-help-item">
                        <div class="shortcut-help-keys"><span class="key">Esc</span></div>
                        <div><strong>Fechar</strong><span>Fecha painel ou janela ativa.</span></div>
                    </div>
                </div>
            </div>

            <div class="modal-footer">
                <button class="btn-sm primary" type="button" onclick="closeShortcutHelp()">
                    <i class="ph ph-check"></i>
                    Entendi
                </button>
            </div>
        </div>
    </div>

    <!-- PAYMENT MODAL -->
    <div class="modal-overlay" id="paymentModal">
        <div class="modal" role="dialog" aria-modal="true" aria-labelledby="paymentModalTitle">
            <div class="modal-header">
                <h2 id="paymentModalTitle"><i class="ph-fill ph-credit-card"></i> Finalizar venda</h2>
                <button class="modal-close" type="button" aria-label="Fechar" onclick="closePayment()"><i class="ph ph-x"></i></button>
            </div>

            <div class="modal-body">
                <!-- Customer -->
                <div class="form-group customer-select-area">
                    <label class="form-label">Cliente (opcional)</label>
                    <input type="text" class="form-input" id="customerSearch" placeholder="Buscar ou digitar nome..." autocomplete="off" oninput="searchCustomers(this.value)">
                    <input type="hidden" id="selectedCustomerId">
                    <div class="customer-dropdown" id="customerDropdown"></div>
                </div>

                <!-- Payment Methods -->
                <div class="form-group">
                    <label class="form-label">Forma de Pagamento</label>
                    <div class="payment-methods-grid" id="paymentMethodsGrid">
                        @foreach($paymentMethods as $pm)
                        <button type="button" class="payment-method-btn" data-method="{{ $pm->value }}" onclick="addPaymentMethod('{{ $pm->value }}', '{{ $pm->getLabel() }}')">
                            @switch($pm->value)
                                @case('dinheiro')<i class="ph ph-money"></i>@break
                                @case('pix')<i class="ph ph-qr-code"></i>@break
                                @case('cartao')<i class="ph ph-credit-card"></i>@break
                                @case('transferencia')<i class="ph ph-bank"></i>@break
                                @case('boleto')<i class="ph ph-barcode"></i>@break
                                @case('cheque')<i class="ph ph-note"></i>@break
                                @default<i class="ph ph-wallet"></i>@break
                            @endswitch
                            {{ $pm->getLabel() }}
                        </button>
                        @endforeach
                    </div>
                </div>

                <!-- Payment Entries -->
                <div id="paymentEntries"></div>

                <!-- A Prazo Toggle -->
                <div class="toggle-row">
                    <span class="toggle-label">Venda a Prazo (pagar depois)</span>
                    <button type="button" class="toggle-switch" id="fiadoToggle" onclick="toggleFiado()"></button>
                </div>

                <!-- A Prazo Options (hidden by default) -->
                <div id="fiadoOptions" hidden>
                    <div class="form-row">
                        <div class="form-group">
                            <label class="form-label">Vencimento</label>
                            <input type="date" class="form-input" id="fiadoDueDate">
                        </div>
                        <div class="form-group">
                            <label class="form-label">Juros % (opcional)</label>
                            <input type="number" class="form-input" id="interestRate" value="0" min="0" max="100" step="0.5">
                        </div>
                    </div>
                </div>

                <!-- Notes -->
                <div class="form-group">
                    <label class="form-label">Observações (opcional)</label>
                    <input type="text" class="form-input" id="saleNotes" placeholder="Observação...">
                </div>

                <!-- Payment Summary -->
                <div class="payment-summary" id="paymentSummary">
                    <div class="payment-summary-row total">
                        <span>Total da Venda</span>
                        <span id="modalTotal">R$ 0,00</span>
                    </div>
                    <div class="payment-summary-row">
                        <span>Total Pago</span>
                        <span id="modalPaid">R$ 0,00</span>
                    </div>
                    <div class="payment-summary-row" id="changeRow" hidden>
                        <span>Troco</span>
                        <span class="change" id="modalChange">R$ 0,00</span>
                    </div>
                    <div class="payment-summary-row" id="remainingRow" hidden>
                        <span>Falta</span>
                        <span class="remaining" id="modalRemaining">R$ 0,00</span>
                    </div>
                </div>
            </div>

            <div class="modal-footer">
                <button class="btn-pdv pdv-secondary-button" onclick="closePayment()">Cancelar</button>
                <button class="btn-pdv btn-pay" id="btnConfirmSale" onclick="confirmSale()" disabled><i class="ph ph-check"></i> Confirmar venda</button>
            </div>
        </div>
    </div>


    <!-- PRICE TABLE CHANGE CONFIRMATION -->
    <div class="modal-overlay" id="priceTableConfirmModal" aria-hidden="true">
        <div class="modal modal-confirm" role="dialog" aria-modal="true" aria-labelledby="priceTableConfirmTitle">
            <div class="modal-header">
                <div class="modal-title-with-icon tone-amber">
                    <span class="modal-title-icon"><i class="ph-fill ph-tag"></i></span>
                    <div>
                        <h2 id="priceTableConfirmTitle">Trocar tabela de preços?</h2>
                        <div class="modal-subtitle">A tabela atual define os valores dos itens da venda.</div>
                    </div>
                </div>
                <button class="modal-close" type="button" onclick="closePriceTableConfirm()" aria-label="Fechar">
                    <i class="ph ph-x"></i>
                </button>
            </div>
            <div class="modal-body">
                <div class="confirm-notice">
                    <i class="ph-fill ph-warning-circle"></i>
                    <div>
                        <strong>O carrinho atual será limpo.</strong>
                        <span>Isso evita misturar produtos com preços de tabelas diferentes.</span>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button class="btn-pdv" type="button" onclick="closePriceTableConfirm()">Manter tabela atual</button>
                <button class="btn-pdv btn-warning" type="button" onclick="confirmPriceTableChange()">
                    <i class="ph ph-arrows-clockwise"></i>
                    Trocar e limpar carrinho
                </button>
            </div>
        </div>
    </div>

    <!-- SUCCESS OVERLAY -->
    <div class="success-overlay" id="successOverlay">
        <div class="success-card">
            <div class="success-icon"><i class="ph ph-check-circle"></i></div>
            <h2>Venda Realizada!</h2>
            <div class="sale-code" id="successCode"></div>
            <div class="sale-total" id="successTotal"></div>
            <div class="sale-change" id="successChange"></div>
            <button class="btn-new-sale" type="button" onclick="newSale()"><i class="ph ph-plus"></i> Nova venda <span class="key">Enter</span></button>
        </div>
    </div>

    <!-- TOAST -->
    <div class="toast" id="toast"></div>

    <!-- NEW CUSTOMER MODAL -->
    <div class="modal-overlay" id="newCustomerModal">
        <div class="modal pdv-small-modal" role="dialog" aria-modal="true" aria-labelledby="newCustomerModalTitle">
            <div class="modal-header">
                <h2 id="newCustomerModalTitle"><i class="ph-fill ph-user-plus"></i> Novo cliente</h2>
                <button class="modal-close" type="button" aria-label="Fechar" onclick="closeNewCustomer()"><i class="ph ph-x"></i></button>
            </div>
            <div class="modal-body">
                <div class="form-group">
                    <label class="form-label">Nome *</label>
                    <input type="text" class="form-input" id="newCustName">
                </div>
                <div class="form-row">
                    <div class="form-group">
                        <label class="form-label">CPF/CNPJ</label>
                        <input type="text" class="form-input" id="newCustDoc">
                    </div>
                    <div class="form-group">
                        <label class="form-label">Telefone</label>
                        <input type="text" class="form-input" id="newCustPhone">
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button class="btn-pdv pdv-secondary-button" onclick="closeNewCustomer()">Cancelar</button>
                <button class="btn-pdv btn-pay" type="button" onclick="saveNewCustomer()"><i class="ph ph-floppy-disk"></i> Salvar cliente</button>
            </div>
        </div>
    </div>

    <script>
    // ============================================================
    // PDV STATE
    // ============================================================
    const TENANT_SLUG = @json(request()->route('tenant') instanceof \App\Models\Tenant ? request()->route('tenant')->slug : request()->route('tenant'));
    const BASE = `/${TENANT_SLUG}/pdv`;
    const CSRF = document.querySelector('meta[name="csrf-token"]').content;
    const DEFAULT_PRICE_TABLE_ID = @json($defaultPdvPriceTable?->id);

    let cart = [];
    let products = [];
    let currentPriceTableId = DEFAULT_PRICE_TABLE_ID;
    let customers = [];
    let discountType = 'value'; // 'value' or 'percent'
    let isFiado = false;
    let paymentEntries = []; // [{method, label, amount}]
    let searchTimeout = null;
    let visibleProducts = [];
    let selectedProductIndex = -1;

    // ============================================================
    // INIT
    // ============================================================
    document.addEventListener('DOMContentLoaded', () => {
        if (currentPriceTableId) {
            loadProducts();
        } else {
            document.getElementById('productsGrid').innerHTML = '<div class="products-empty"><div><i class="ph ph-warning-circle"></i> Configure uma tabela de preços padrão do PDV antes de iniciar vendas.</div></div>';
            document.getElementById('priceTableSelect').disabled = true;
        }
        loadStats();
        loadCustomers();
        initResizablePanels();

        // Não abre o teclado automaticamente em celular/tablet.
        if (window.innerWidth >= 1024 && window.matchMedia('(pointer: fine)').matches) {
            window.setTimeout(() => document.getElementById('searchInput')?.focus(), 80);
        }

        const closeButton = document.getElementById('cartCloseBtn');

        function syncResponsiveCart() {
            const cart = document.getElementById('cartPanel');
            const syncCartRole = () => {
                if (window.innerWidth < 1024 && cart.classList.contains('open')) {
                    cart.setAttribute('role','dialog');
                    cart.setAttribute('aria-modal','true');
                } else {
                    cart.removeAttribute('role');
                    cart.removeAttribute('aria-modal');
                }
            };
            syncCartRole();
            if (!cart.dataset.observed) {
                cart.dataset.observed = 'true';
                new MutationObserver(syncCartRole).observe(cart,{attributes:true,attributeFilter:['class']});
            }
            if (closeButton) {
                closeButton.hidden = window.innerWidth >= 1024;
            }
        }

        syncResponsiveCart();
        window.addEventListener('resize', syncResponsiveCart);
    });

    // ============================================================
    // KEYBOARD SHORTCUTS
    // ============================================================
    document.addEventListener('keydown', (event) => {
        const target = event.target;
        const isTyping = target instanceof HTMLInputElement
            || target instanceof HTMLTextAreaElement
            || target instanceof HTMLSelectElement
            || target?.isContentEditable;

        if (event.key === 'F1') {
            event.preventDefault();
            switchTab('venda');
            window.setTimeout(() => document.getElementById('searchInput')?.focus(), 0);
            return;
        }

        if (event.key === 'F2') {
            event.preventDefault();
            if (cart.length > 0) openPayment();
            return;
        }

        if (event.key === 'F3') {
            event.preventDefault();
            switchTab('clientes');
            return;
        }

        if (event.key === 'F4') {
            event.preventDefault();
            switchTab('fiado');
            return;
        }

        if (event.key === 'F6') {
            event.preventDefault();
            switchTab('historico');
            return;
        }

        if (event.key === 'F7') {
            event.preventDefault();
            focusDiscount();
            return;
        }

        if (event.key === 'F10') {
            event.preventDefault();
            openShortcutHelp();
            return;
        }

        if (event.ctrlKey && event.key === 'Delete') {
            event.preventDefault();
            clearCart();
            return;
        }

        if (event.key === 'Escape') {
            if (window.sgcOverlayBack?.()) { event.preventDefault(); return; }
            closeCart();
            document.getElementById('searchResults')?.classList.remove('active');
            return;
        }

        if (event.key === 'Enter' && document.getElementById('successOverlay')?.classList.contains('active')) {
            event.preventDefault();
            newSale();
            return;
        }

        const salePanelActive = document.getElementById('panelVenda')?.classList.contains('active');

        if (
            salePanelActive
            && (!isTyping || target === document.getElementById('searchInput'))
            && (event.key === 'ArrowDown' || event.key === 'ArrowUp')
        ) {
            event.preventDefault();
            moveProductSelection(event.key === 'ArrowDown' ? 1 : -1);
            return;
        }

        if (
            salePanelActive
            && event.key === 'Enter'
            && (!isTyping || target === document.getElementById('searchInput'))
            && selectedProductIndex >= 0
            && !document.querySelector('.modal-overlay.active')
        ) {
            const selected = visibleProducts[selectedProductIndex];

            if (selected) {
                event.preventDefault();
                addToCart(selected.id);

                if (target === document.getElementById('searchInput')) {
                    target.select();
                }
            }
        }
    });

    function openShortcutHelp() {
        document.getElementById('shortcutModal')?.classList.add('active');
    }

    function closeShortcutHelp() {
        document.getElementById('shortcutModal')?.classList.remove('active');
    }

    function focusDiscount() {
        switchTab('venda');
        window.setTimeout(() => {
            const discount = document.getElementById('discountInput');
            if (!cart.length || !discount) {
                document.getElementById('searchInput')?.focus();
                showToast('Adicione um produto antes de aplicar desconto');
                return;
            }
            discount.focus();
            discount.select();
        }, 0);
    }

    function initResizablePanels() {
        const resizer = document.getElementById('panelResizer');
        const layout = document.getElementById('pdvSplit');

        if (!resizer || !layout) return;

        const storedWidth = Number(localStorage.getItem('pdv.cartWidth'));

        if (Number.isFinite(storedWidth) && storedWidth >= 320 && storedWidth <= 620) {
            document.documentElement.style.setProperty('--cart-width', `${storedWidth}px`);
        }

        let dragging = false;

        const setWidthFromPointer = (clientX) => {
            const bounds = layout.getBoundingClientRect();
            const width = Math.max(320, Math.min(620, bounds.right - clientX));
            document.documentElement.style.setProperty('--cart-width', `${width}px`);
            localStorage.setItem('pdv.cartWidth', String(Math.round(width)));
        };

        resizer.addEventListener('pointerdown', (event) => {
            if (window.innerWidth < 1024) return;

            dragging = true;
            resizer.classList.add('is-dragging');
            resizer.setPointerCapture(event.pointerId);
            event.preventDefault();
        });

        resizer.addEventListener('pointermove', (event) => {
            if (!dragging) return;
            setWidthFromPointer(event.clientX);
        });

        const stopDragging = (event) => {
            if (!dragging) return;
            dragging = false;
            resizer.classList.remove('is-dragging');

            if (resizer.hasPointerCapture?.(event.pointerId)) {
                resizer.releasePointerCapture(event.pointerId);
            }
        };

        resizer.addEventListener('pointerup', stopDragging);
        resizer.addEventListener('pointercancel', stopDragging);

        resizer.addEventListener('dblclick', () => {
            document.documentElement.style.setProperty('--cart-width', '420px');
            localStorage.removeItem('pdv.cartWidth');
        });

        resizer.addEventListener('keydown', (event) => {
            if (!['ArrowLeft', 'ArrowRight', 'Home'].includes(event.key)) return;

            event.preventDefault();

            if (event.key === 'Home') {
                document.documentElement.style.setProperty('--cart-width', '420px');
                localStorage.removeItem('pdv.cartWidth');
                return;
            }

            const current = parseInt(
                getComputedStyle(document.documentElement).getPropertyValue('--cart-width'),
                10
            ) || 420;

            const next = event.key === 'ArrowLeft'
                ? Math.min(620, current + 20)
                : Math.max(320, current - 20);

            document.documentElement.style.setProperty('--cart-width', `${next}px`);
            localStorage.setItem('pdv.cartWidth', String(next));
        });
    }

    function moveProductSelection(delta) {
        if (!visibleProducts.length) return;

        selectedProductIndex += delta;

        if (selectedProductIndex < 0) {
            selectedProductIndex = visibleProducts.length - 1;
        }

        if (selectedProductIndex >= visibleProducts.length) {
            selectedProductIndex = 0;
        }

        syncProductSelection();
    }

    function selectProductIndex(index) {
        selectedProductIndex = index;
        syncProductSelection();
    }

    function syncProductSelection() {
        const rows = Array.from(document.querySelectorAll('[data-product-index]'));

        rows.forEach((row, index) => {
            const selected = index === selectedProductIndex;
            row.classList.toggle('is-selected', selected);
            row.setAttribute('aria-selected', selected ? 'true' : 'false');

            if (selected) {
                row.scrollIntoView({ block: 'nearest' });
            }
        });
    }

    // ============================================================
    // API HELPERS
    // ============================================================
    async function api(url, method = 'GET', body = null) {
        const opts = {
            method,
            credentials: 'same-origin',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': CSRF,
                'Accept': 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
            },
        };
        if (body) opts.body = JSON.stringify(body);
        const res = await fetch(BASE + url, opts);
        if (!res.ok) {
            const err = await res.json().catch(() => ({}));
            throw new Error(err.message || `Erro ${res.status}`);
        }
        return res.json();
    }

    // ============================================================
    // PRODUCTS
    // ============================================================
    async function loadProducts() {
        if (!currentPriceTableId) return;
        try {
            products = await api(`/products?price_table_id=${encodeURIComponent(currentPriceTableId)}`);
            renderProducts(products);
        } catch (e) {
            showToast('Erro ao carregar produtos');
        }
    }

    let pendingPriceTableId = null;

    function changePriceTable(priceTableId) {
        if (!priceTableId || Number(priceTableId) === Number(currentPriceTableId)) return;

        if (cart.length) {
            pendingPriceTableId = Number(priceTableId);
            document.getElementById('priceTableSelect').value = String(currentPriceTableId);
            const modal = document.getElementById('priceTableConfirmModal');
            modal?.classList.add('active');
            modal?.setAttribute('aria-hidden', 'false');
            return;
        }

        applyPriceTableChange(Number(priceTableId));
    }

    function applyPriceTableChange(priceTableId) {
        currentPriceTableId = Number(priceTableId);
        pendingPriceTableId = null;
        cart = [];
        document.getElementById('discountInput').value = '0';
        document.getElementById('priceTableSelect').value = String(currentPriceTableId);
        renderCart();
        loadProducts();
        showToast('Tabela de preços alterada', 'success');
    }

    function confirmPriceTableChange() {
        if (!pendingPriceTableId) return closePriceTableConfirm();
        const nextId = pendingPriceTableId;
        closePriceTableConfirm(false);
        applyPriceTableChange(nextId);
    }

    function closePriceTableConfirm(resetSelect = true) {
        const modal = document.getElementById('priceTableConfirmModal');
        modal?.classList.remove('active');
        modal?.setAttribute('aria-hidden', 'true');
        if (resetSelect && currentPriceTableId) {
            document.getElementById('priceTableSelect').value = String(currentPriceTableId);
        }
        pendingPriceTableId = null;
    }

    function renderProducts(list) {
        const grid = document.getElementById('productsGrid');
        const counter = document.getElementById('productCount');

        visibleProducts = Array.isArray(list) ? list : [];

        if (counter) {
            counter.textContent = String(visibleProducts.length);
        }

        if (!visibleProducts.length) {
            selectedProductIndex = -1;
            grid.innerHTML = `
                <div class="products-empty">
                    <div>
                        <i class="ph ph-package"></i>
                        Nenhum produto encontrado
                    </div>
                </div>
            `;
            return;
        }

        if (selectedProductIndex < 0 || selectedProductIndex >= visibleProducts.length) {
            selectedProductIndex = 0;
        }

        grid.innerHTML = visibleProducts.map((product, index) => {
            const stock = Number(product.current_stock || 0);
            const stockClass = stock <= 0
                ? 'stock-out'
                : stock <= 5
                    ? 'stock-low'
                    : 'stock-ok';

            const stockLabel = stock <= 0
                ? 'Sem estoque'
                : `${stock.toLocaleString('pt-BR', { maximumFractionDigits: 3 })} ${esc(product.unit || 'un')}`;

            return `
                <button
                    type="button"
                    class="product-row ${index === selectedProductIndex ? 'is-selected' : ''}"
                    data-product-index="${index}"
                    role="option"
                    aria-selected="${index === selectedProductIndex ? 'true' : 'false'}"
                    onclick="addToCart(${Number(product.id)})"
                    onmouseenter="selectProductIndex(${index})"
                >
                    <span class="product-main">
                        <span class="product-icon">${product.icon_url ? `<img src="${esc(product.icon_url)}" width="36" height="36" loading="lazy" alt="">` : '<i class="ph ph-package"></i>'}</span>
                        <span class="product-copy">
                            <span class="product-card-name">${esc(product.name)}</span>
                            <span class="product-card-sku">${product.sku ? `Código: ${esc(product.sku)}` : 'Sem código cadastrado'}</span>
                        </span>
                    </span>
                    <span class="product-cell product-unit-cell">${esc(product.unit || 'un')}</span>
                    <span class="product-cell product-stock-cell">
                        <span class="product-card-stock ${stockClass}">${stockLabel}</span>
                    </span>
                    <span class="product-cell product-card-price">${unitPriceLabel(product.sale_price)}</span>
                    <span class="product-add" aria-hidden="true"><i class="ph ph-plus"></i></span>
                </button>
            `;
        }).join('');

        syncProductSelection();
    }

    // ============================================================
    // SEARCH
    // ============================================================
    const searchInput = document.getElementById('searchInput');
    const searchResults = document.getElementById('searchResults');

    searchInput.addEventListener('input', (e) => {
        const q = e.target.value.trim();
        clearTimeout(searchTimeout);

        if (q.length < 1) {
            searchResults.classList.remove('active');
            selectedProductIndex = products.length ? 0 : -1;
            renderProducts(products);
            return;
        }

        // Filter locally first
        const filtered = products.filter(p =>
            p.name.toLowerCase().includes(q.toLowerCase()) ||
            (p.sku && p.sku.toLowerCase().includes(q.toLowerCase()))
        );
        selectedProductIndex = filtered.length ? 0 : -1;
        renderProducts(filtered);

        // Also show dropdown for quick pick
        if (filtered.length > 0 && filtered.length <= 10) {
            searchResults.innerHTML = filtered.map(p => `
                <div class="search-item" onclick="addToCart(${p.id}); searchInput.value=''; searchResults.classList.remove('active'); renderProducts(products);">
                    <span class="search-item-icon">${p.icon_url ? '<img width="32" height="32" alt="" src="'+esc(p.icon_url)+'">' : '<i class="ph ph-package"></i>'}</span>
                    <span class="search-item-info">
                        <span class="search-item-name">${esc(p.name)}</span>
                        <span class="search-item-meta">${p.sku ? esc(p.sku) + ' · ' : ''}${Number(p.current_stock).toLocaleString('pt-BR', { maximumFractionDigits: 3 })} ${esc(p.unit || 'un')}</span>
                    </span>
                    <span class="search-item-price">${unitPriceLabel(p.sale_price)}</span>
                </div>`).join('');
            searchResults.classList.add('active');
        } else {
            searchResults.classList.remove('active');
        }
    });

    // Close dropdown on outside click
    document.addEventListener('click', (e) => {
        if (!e.target.closest('.search-wrapper')) {
            searchResults.classList.remove('active');
        }
        if (!e.target.closest('.customer-select-area')) {
            document.getElementById('customerDropdown').classList.remove('active');
        }
    });

    // ============================================================
    // CART MANAGEMENT
    // ============================================================
    function addToCart(productId) {
        const product = products.find(p => Number(p.id) === Number(productId));
        if (!product) return;

        const existing = cart.find(c => Number(c.product_id) === Number(productId));
        if (existing) {
            existing.quantity = (Math.round(existing.quantity * 1000) + 1000) / 1000;
        } else {
            cart.push({
                product_id: productId,
                name: product.name,
                sku: product.sku,
                icon_url: product.icon_url,
                unit_price: parseFloat(product.sale_price) || 0,
                quantity: 1,
                discount: 0,
                unit: product.unit || 'un',
                stock: parseFloat(product.current_stock) || 0,
            });
        }

        renderCart();
        showToast(`${product.name} adicionado`);
    }

    function removeFromCart(index) {
        cart.splice(index, 1);
        renderCart();
    }

    function updateQty(index, delta) {
        if (!cart[index]) return;
        const next = Math.max(0.001, Number(cart[index].quantity || 0) + Number(delta || 0));
        cart[index].quantity = Math.round(next * 1000) / 1000;
        renderCart();
    }

    function setQty(index, val) {
        if (!cart[index]) return;
        const n = Number.parseFloat(String(val).replace(',', '.'));
        if (!Number.isFinite(n) || n <= 0) {
            renderCart();
            showToast('Informe uma quantidade maior que zero');
            return;
        }
        cart[index].quantity = Math.round(n * 1000) / 1000;
        renderCart();
    }

    function clearCart() {
        if (cart.length === 0) return;
        cart = [];
        document.getElementById('discountInput').value = '0';
        renderCart();
    }

    function renderCart() {
        const container = document.getElementById('cartItems');
        const discountSection = document.getElementById('discountSection');
        const paymentButton = document.getElementById('btnPay');

        if (!container) return;

        if (!cart.length) {
            container.innerHTML = `
                <div class="cart-empty" id="cartEmpty">
                    <i class="ph ph-shopping-cart-simple"></i>
                    <p>Busque um produto e pressione Enter para iniciar a venda.</p>
                </div>
            `;

            if (discountSection) discountSection.hidden = true;
            if (paymentButton) paymentButton.disabled = true;
        } else {
            if (discountSection) discountSection.hidden = false;
            if (paymentButton) paymentButton.disabled = false;

            let running = 0n;
            container.innerHTML = cart.map((item, index) => {
                const before = (running + 50000n) / 100000n;
                running += lineUnits(item);
                const total = Number((running + 50000n) / 100000n - before) / 100;

                return `
                    <div class="cart-item slide-up">
                        <div class="cart-item-info">
                            <div class="cart-item-name pdv-product-icon">${item.icon_url ? '<img width="24" height="24" alt="" src="'+esc(item.icon_url)+'">' : ''}${esc(item.name)}</div>
                            <div class="cart-item-detail">${unitPriceLabel(item.unit_price)} / ${esc(item.unit)}</div>
                        </div>

                        <div class="cart-item-qty">
                            <button class="qty-btn" type="button" onclick="updateQty(${index}, -1)" aria-label="Diminuir quantidade">
                                <i class="ph ph-minus"></i>
                            </button>
                            <input
                                class="qty-val"
                                type="number"
                                value="${item.quantity}"
                                min="0.001"
                                step="0.001"
                                inputmode="decimal"
                                onchange="setQty(${index}, this.value)"
                                aria-label="Quantidade de ${esc(item.name)}"
                            >
                            <button class="qty-btn" type="button" onclick="updateQty(${index}, 1)" aria-label="Aumentar quantidade">
                                <i class="ph ph-plus"></i>
                            </button>
                        </div>

                        <div class="cart-item-total">${money(total)}</div>

                        <button class="cart-item-remove" type="button" onclick="removeFromCart(${index})" aria-label="Remover ${esc(item.name)}">
                            <i class="ph ph-x"></i>
                        </button>
                    </div>
                `;
            }).join('');
        }

        updateTotals();
        updateCartBadge();
    }

    // Quantity (3 places) × unit price (4 places), rounded only at checkout.
    function lineUnits(item) {
        return BigInt(Math.round(item.quantity * 1000)) * BigInt(Math.round(item.unit_price * 10000))
            - BigInt(Math.round(item.discount * 100)) * 100000n;
    }

    function cartAmounts() {
        const raw = cart.reduce((sum, item) => sum + lineUnits(item), 0n);
        const cents = (raw + 50000n) / 100000n;
        const input = BigInt(Math.max(0, Math.round((Number(document.getElementById('discountInput').value) || 0) * 100)));
        const discount = discountType === 'percent' ? (raw * input + 500000000n) / 1000000000n : input;
        const applied = discount > cents ? cents : discount;
        return {subtotal: Number(cents) / 100, discountAmt: Number(applied) / 100, total: Number(cents - applied) / 100};
    }

    function updateTotals() {
        const {subtotal, discountAmt, total} = cartAmounts();

        document.getElementById('subtotalDisplay').textContent = money(subtotal);
        document.getElementById('totalDisplay').textContent = money(total);

        if (discountAmt > 0) {
            document.getElementById('discountDisplay').hidden = false;
            document.getElementById('discountValueDisplay').textContent = `- ${money(discountAmt)}`;
        } else {
            document.getElementById('discountDisplay').hidden = true;
        }
    }

    function updateCartBadge() {
        const count = cart.length;
        const cartCount = document.getElementById('cartCount');
        const fabCount = document.getElementById('cartFabCount');

        if (cartCount) cartCount.textContent = String(count);
        if (fabCount) fabCount.textContent = String(count);
    }

    function setDiscountType(type) {
        discountType = type;
        document.getElementById('discountTypeR').classList.toggle('active', type === 'value');
        document.getElementById('discountTypeP').classList.toggle('active', type === 'percent');
        updateTotals();
    }

    // ============================================================
    // CART MOBILE
    // ============================================================
    function openCart() {
        document.getElementById('cartPanel').classList.add('open');
    }

    function closeCart() {
        document.getElementById('cartPanel').classList.remove('open');
    }

    // ============================================================
    // PAYMENT MODAL
    // ============================================================
    function openPayment() {
        if (cart.length === 0) return;
        paymentEntries = [];
        isFiado = false;
        document.getElementById('fiadoToggle').classList.remove('active');
        document.getElementById('fiadoOptions').hidden = true;
        document.getElementById('customerSearch').value = '';
        document.getElementById('selectedCustomerId').value = '';
        document.getElementById('saleNotes').value = '';
        document.getElementById('fiadoDueDate').value = '';
        document.getElementById('interestRate').value = '0';

        // Calculate total for modal
        updatePaymentSummary();
        renderPaymentEntries();

        document.getElementById('paymentModal').classList.add('active');
        // set total display
        const total = getGrandTotal();
        document.getElementById('modalTotal').textContent = money(total);
    }

    function closePayment() {
        document.getElementById('paymentModal').classList.remove('active');
    }

    function getGrandTotal() {
        return cartAmounts().total;
    }

    function addPaymentMethod(method, label) {
        // If already exists, don't add duplicate
        if (paymentEntries.find(p => p.method === method)) {
            showToast('Método já adicionado');
            return;
        }

        const total = getGrandTotal();
        const paid = paymentSum(paymentEntries);
        const remaining = Math.max(0, Math.round(total * 100) - Math.round(paid * 100)) / 100;

        paymentEntries.push({ method, label, amount: remaining });
        renderPaymentEntries();
        updatePaymentSummary();
    }

    function removePaymentEntry(index) {
        paymentEntries.splice(index, 1);
        renderPaymentEntries();
        updatePaymentSummary();
    }

    function updatePaymentAmount(index, val) {
        paymentEntries[index].amount = Math.max(0, Math.round((Number(val) || 0) * 100)) / 100;
        updatePaymentSummary();
    }

    function renderPaymentEntries() {
        const container = document.getElementById('paymentEntries');
        if (paymentEntries.length === 0) {
            container.innerHTML = '<div class="pdv-center pdv-muted">Selecione a forma de pagamento acima</div>';
            return;
        }

        container.innerHTML = paymentEntries.map((p, i) => `
            <div class="payment-entry">
                <span class="payment-entry-method">${esc(p.label)}</span>
                <input type="number" class="payment-entry-amount" value="${p.amount.toFixed(2)}" min="0" step="0.01" oninput="updatePaymentAmount(${i}, this.value)">
                <button class="payment-entry-remove" type="button" onclick="removePaymentEntry(${i})">
                    <i class="ph ph-x"></i>
                </button>
            </div>`).join('');
    }

    function paymentSum(entries) {
        return entries.reduce((cents, entry) => cents + Math.round(entry.amount * 100), 0) / 100;
    }

    function updatePaymentSummary() {
        const total = getGrandTotal();
        const paid = isFiado ? 0 : paymentSum(paymentEntries);
        const change = Math.max(0, Math.round(paid * 100) - Math.round(total * 100)) / 100;
        const remaining = Math.max(0, Math.round(total * 100) - Math.round(paid * 100)) / 100;

        document.getElementById('modalTotal').textContent = money(total);
        document.getElementById('modalPaid').textContent = money(paid);

        const changeRow = document.getElementById('changeRow');
        const remainingRow = document.getElementById('remainingRow');

        if (change > 0) {
            changeRow.hidden = false;
            document.getElementById('modalChange').textContent = money(change);
        } else {
            changeRow.hidden = true;
        }

        if (!isFiado && remaining > 0) {
            remainingRow.hidden = false;
            document.getElementById('modalRemaining').textContent = money(remaining);
        } else {
            remainingRow.hidden = true;
        }

        // Venda a prazo precisa identificar o cliente; evita gerar crédito sem referência.
        const customerReady = document.getElementById('customerSearch').value.trim().length >= 2;
        const canConfirm = isFiado ? customerReady : paid >= total && paymentEntries.every(p => p.amount > 0);
        document.getElementById('btnConfirmSale').disabled = !canConfirm;
    }

    // ============================================================
    // FIADO
    // ============================================================
    function toggleFiado() {
        isFiado = !isFiado;
        document.getElementById('fiadoToggle').classList.toggle('active', isFiado);
        document.getElementById('fiadoOptions').hidden = !isFiado;

        if (isFiado) {
            // Clear payment entries — fiado means no immediate payment
            paymentEntries = [];
            renderPaymentEntries();

            if (!document.getElementById('customerSearch').value.trim()) {
                window.setTimeout(() => document.getElementById('customerSearch')?.focus(), 80);
            }
        }
        updatePaymentSummary();
    }

    // ============================================================
    // CUSTOMERS
    // ============================================================
    let newCustomerContext = 'payment';

    async function loadCustomers() {
        try { customers = await api('/customers'); } catch(e) { customers = []; }
    }

    function searchCustomers(q) {
        const dropdown = document.getElementById('customerDropdown');

        // Se o usuário editar o texto depois de selecionar alguém,
        // remove o ID antigo para não vincular a venda ao cliente errado.
        document.getElementById('selectedCustomerId').value = '';
        updatePaymentSummary();
        if (!q || q.length < 1) {
            dropdown.classList.remove('active');
            return;
        }

        const filtered = customers.filter(c => c.name.toLowerCase().includes(q.toLowerCase()));
        let html = filtered.slice(0, 8).map(c => {
            const safeNameArg = inlineArg(c.name);
            return `
            <div class="customer-option" onclick="selectCustomer(${c.id}, decodeURIComponent('${safeNameArg}'))">
                <div class="name">${esc(c.name)}</div>
                <div class="meta">${esc(c.cpf_cnpj || '')} ${c.phone ? '· ' + esc(c.phone) : ''}</div>
            </div>`;
        }).join('');

        html += `<div class="customer-option pdv-primary pdv-strong" onclick="openNewCustomer()">
            + Cadastrar novo cliente
        </div>`;

        dropdown.innerHTML = html;
        dropdown.classList.add('active');
    }

    function selectCustomer(id, name) {
        document.getElementById('customerSearch').value = name;
        document.getElementById('selectedCustomerId').value = id;
        document.getElementById('customerDropdown').classList.remove('active');
        updatePaymentSummary();
    }

    function openNewCustomer() {
        newCustomerContext = 'payment';
        document.getElementById('newCustomerModal').classList.add('active');
        document.getElementById('customerDropdown').classList.remove('active');
        document.getElementById('newCustName').value = document.getElementById('customerSearch').value;
        document.getElementById('newCustName').focus();
    }

    function closeNewCustomer() {
        document.getElementById('newCustomerModal').classList.remove('active');
    }

    async function saveNewCustomer() {
        const name = document.getElementById('newCustName').value.trim();
        if (!name) { showToast('Nome é obrigatório'); return; }

        try {
            const res = await api('/customers', 'POST', {
                name,
                cpf_cnpj: document.getElementById('newCustDoc').value.trim() || null,
                phone: document.getElementById('newCustPhone').value.trim() || null,
            });

            if (res.success) {
                customers.push(res.customer);

                if (newCustomerContext === 'clients') {
                    closeNewCustomer();
                    await loadClientesPanel();
                    showToast('Cliente cadastrado!', 'success');
                } else {
                    selectCustomer(res.customer.id, res.customer.name);
                    closeNewCustomer();
                    showToast('Cliente cadastrado!', 'success');
                }
            }
        } catch(e) {
            showToast('Erro ao salvar cliente');
        }
    }

    // ============================================================
    // CONFIRM SALE
    // ============================================================
    async function confirmSale() {
        const btn = document.getElementById('btnConfirmSale');
        btn.disabled = true;
        btn.textContent = 'Processando...';

        const discInput = parseFloat(document.getElementById('discountInput').value) || 0;
        const discountAmount = discountType === 'value' ? discInput : 0;
        const discountPercent = discountType === 'percent' ? discInput : 0;

        if (isFiado && document.getElementById('customerSearch').value.trim().length < 2) {
            showToast('Informe o cliente para registrar uma venda a prazo', 'danger');
            document.getElementById('customerSearch').focus();
            btn.disabled = false;
            btn.innerHTML = '<i class="ph ph-check"></i> Confirmar venda';
            return;
        }

        const payload = {
            price_table_id: currentPriceTableId,
            items: cart.map(c => ({
                product_id: c.product_id,
                quantity: c.quantity,
                unit_price: c.unit_price,
                discount: c.discount,
            })),
            payments: isFiado ? [] : paymentEntries.map(p => ({
                payment_method: p.method,
                amount: p.amount.toFixed(2),
            })),
            discount_amount: discountAmount,
            discount_percent: discountPercent,
            pdv_customer_id: document.getElementById('selectedCustomerId').value || null,
            customer_name: document.getElementById('customerSearch').value.trim() || null,
            is_fiado: isFiado,
            fiado_due_date: isFiado ? document.getElementById('fiadoDueDate').value || null : null,
            interest_rate: isFiado ? parseFloat(document.getElementById('interestRate').value) || 0 : 0,
            notes: document.getElementById('saleNotes').value.trim() || null,
        };

        try {
            const res = await api('/sale', 'POST', payload);
            if (res.success) {
                closePayment();
                showSuccess(res.sale);
                loadStats();
            } else {
                showToast(res.message || 'Erro ao processar venda');
            }
        } catch(e) {
            showToast(e.message || 'Erro ao processar venda');
        } finally {
            btn.disabled = false;
            btn.innerHTML = '<i class="ph ph-check"></i> Confirmar venda';
        }
    }

    // ============================================================
    // SUCCESS
    // ============================================================
    function showSuccess(sale) {
        document.getElementById('successCode').textContent = sale.code;
        document.getElementById('successTotal').textContent = money(sale.total);

        if (sale.is_fiado) {
            document.getElementById('successChange').textContent = 'Venda Fiado';
        } else if (sale.change_amount > 0) {
            document.getElementById('successChange').textContent = `Troco: ${money(sale.change_amount)}`;
        } else {
            document.getElementById('successChange').textContent = '';
        }

        document.getElementById('successOverlay').classList.add('active');
    }

    function newSale() {
        document.getElementById('successOverlay').classList.remove('active');
        cart = [];
        paymentEntries = [];
        isFiado = false;
        document.getElementById('discountInput').value = '0';
        renderCart();
        loadProducts(); // refresh stock
        document.getElementById('searchInput').value = '';
        document.getElementById('searchInput').focus();
    }

    // ============================================================
    // STATS
    // ============================================================
    async function loadStats() {
        try {
            const stats = await api('/stats');
            document.getElementById('statTotal').textContent = money(stats.total_today);
            document.getElementById('statCount').textContent = stats.sales_count;
            document.getElementById('statFiado').textContent = money(stats.fiado_pending);
        } catch(e) {}
    }

    // ============================================================
    // HELPERS
    // ============================================================
    function unitPriceLabel(value) {
        return Number(value).toLocaleString('pt-BR', {style:'currency', currency:'BRL', maximumFractionDigits:4});
    }

    function money(val) {
        return 'R$ ' + Number(val || 0).toLocaleString('pt-BR', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    }

    function formatQty(val) {
        return Number(val || 0).toLocaleString('pt-BR', {
            minimumFractionDigits: 0,
            maximumFractionDigits: 3,
        });
    }

    function inlineArg(value) {
        return encodeURIComponent(String(value ?? '')).replace(/'/g, '%27');
    }

    function parseLocalDate(value) {
        if (!value) return null;
        const raw = String(value);
        const match = raw.match(/^(\d{4})-(\d{2})-(\d{2})$/);

        if (match) {
            return new Date(Number(match[1]), Number(match[2]) - 1, Number(match[3]));
        }

        const parsed = new Date(raw);
        return Number.isNaN(parsed.getTime()) ? null : parsed;
    }

    function formatLocalDate(value) {
        const date = parseLocalDate(value);
        return date ? date.toLocaleDateString('pt-BR') : '—';
    }

    function isPastLocalDate(value) {
        const date = parseLocalDate(value);
        if (!date) return false;

        const today = new Date();
        today.setHours(0, 0, 0, 0);
        date.setHours(0, 0, 0, 0);

        return date < today;
    }

    function esc(str) {
        const d = document.createElement('div');
        d.textContent = str || '';
        return d.innerHTML;
    }

    function showToast(msg, type = 'default') {
        const toast = document.getElementById('toast');
        toast.textContent = msg;
        toast.classList.toggle('pdv-toast-success', type === 'success');
        toast.classList.toggle('pdv-toast-danger', type === 'danger');
        toast.classList.add('show');
        setTimeout(() => toast.classList.remove('show'), 2800);
    }

    // ============================================================
    // TAB SYSTEM
    // ============================================================
    let currentTab = 'venda';

    function switchTab(tab) {
        currentTab = tab;
        document.querySelectorAll('.tab-panel').forEach(p => p.classList.remove('active'));
        document.querySelectorAll('.pdv-tab-btn').forEach(b => {
            b.classList.remove('active');
            b.setAttribute('aria-selected', 'false');
        });

        const panel = document.getElementById('panel' + tab.charAt(0).toUpperCase() + tab.slice(1));
        const button = document.getElementById('tabBtn' + tab.charAt(0).toUpperCase() + tab.slice(1));

        panel?.classList.add('active');
        button?.classList.add('active');
        button?.setAttribute('aria-selected', 'true');

        if (tab === 'fiado') loadFiado();
        if (tab === 'clientes') loadClientesPanel();
        if (tab === 'historico') loadHistorico();
    }

    // ============================================================
    // FIADO TAB
    // ============================================================
    let allFiadoSales = [];

    async function loadFiado() {
        const list = document.getElementById('fiadoList');
        list.innerHTML = '<div class="pdv-empty"><i class="ph ph-spinner-gap"></i> Carregando…</div>';
        try {
            allFiadoSales = await api('/history-api?status=completed&is_fiado=1&per_page=100');
            allFiadoSales = (allFiadoSales.data || []).filter(s => s.is_fiado);
            renderFiado(allFiadoSales);
            updateFiadoBadge();
        } catch(e) {
            list.innerHTML = '<div class="pdv-empty pdv-error">Erro ao carregar</div>';
        }
    }

    function filterFiado(q) {
        const f = document.getElementById('fiadoFilter').value;
        let list = allFiadoSales;
        if (q) {
            const lq = q.toLowerCase();
            list = list.filter(s =>
                (s.display_name || s.customer_name || '').toLowerCase().includes(lq) ||
                s.code.toLowerCase().includes(lq)
            );
        }
        if (f === 'pending') list = list.filter(s => (s.fiado_remaining > 0));
        if (f === 'overdue') list = list.filter(s => s.fiado_remaining > 0 && isPastLocalDate(s.fiado_due_date));
        if (f === 'paid') list = list.filter(s => s.fiado_remaining <= 0);
        renderFiado(list);
    }

    function renderFiado(sales) {
        const list = document.getElementById('fiadoList');
        if (!sales.length) {
            list.innerHTML = '<div class="pdv-empty"><i class="ph ph-clock-counter-clockwise pdv-empty-icon"></i><p>Nenhum fiado encontrado</p></div>';
            return;
        }

        list.innerHTML = sales.map(s => {
            const remaining = parseFloat(s.fiado_remaining) || 0;
            const isPaid = remaining <= 0;
            const isOverdue = !isPaid && isPastLocalDate(s.fiado_due_date);
            const tone = isPaid ? 'pdv-success' : isOverdue ? 'pdv-error' : 'pdv-warning';
            const label = isPaid ? 'Quitado' : isOverdue ? 'Vencido' : 'Pendente';
            const due = s.fiado_due_date ? formatLocalDate(s.fiado_due_date) : '—';
            return `
            <div class="fiado-card">
                <div class="fiado-card-header">
                    <div>
                        <div class="pdv-name">${esc(s.display_name || s.customer_name || 'Consumidor')}</div>
                        <div class="pdv-muted">${s.code} · ${new Date(s.created_at).toLocaleDateString('pt-BR')}</div>
                    </div>
                    <div class="pdv-right">
                        <div class="fiado-amount-due ${tone}">${money(remaining)}</div>
                        <div class="pdv-muted pdv-strong ${tone}">${label}</div>
                    </div>
                </div>
                <div class="fiado-card-body pdv-row pdv-mb pdv-spaced">
                    <span>Total venda: <strong>${money(s.total)}</strong></span>
                    <span>Vencimento: <strong>${due}</strong></span>
                    <span>Itens: <strong>${s.items ? s.items.length : '—'}</strong></span>
                </div>
                <div class="pdv-row">
                    <button class="btn-sm" onclick="openSaleDetail('${s.id}')">
                        Ver Detalhes
                    </button>
                    ${!isPaid ? `
                    <button class="btn-sm primary" onclick="openPayFiado(${s.id}, decodeURIComponent('${inlineArg(s.display_name || s.customer_name || 'Consumidor')}'), ${remaining}, decodeURIComponent('${inlineArg(s.code)}'))">
                        <i class="ph ph-currency-circle-dollar"></i> Receber pagamento
                    </button>` : ''}
                    <a href="${BASE}/sale/${s.id}/receipt" target="_blank" class="btn-sm">
                        <i class="ph ph-printer"></i> Imprimir
                    </a>
                </div>
            </div>`;
        }).join('');
    }

    function updateFiadoBadge() {
        const pending = allFiadoSales.filter(s => parseFloat(s.fiado_remaining) > 0).length;
        const badge = document.getElementById('fiadoBadge');
        if (pending > 0) {
            badge.textContent = pending;
            badge.hidden = false;
        } else {
            badge.hidden = true;
        }
    }

    // Modal Pagar A Prazo
    let payFiadoId = null;
    let payFiadoRemaining = 0;
    let pfEntries = []; // [{method, label, amount}]

    function openPayFiado(saleId, clientName, remaining, code) {
        payFiadoId = saleId;
        payFiadoRemaining = remaining;
        pfEntries = [];

        document.getElementById('pfClientName').textContent = `${code} · ${clientName}`;
        document.getElementById('pfRemaining').textContent = money(remaining);
        document.getElementById('pfTotalVenda').textContent = '—';
        document.getElementById('pfJaPago').textContent = '—';
        document.getElementById('pfNotes').value = '';
        document.getElementById('pfHistorico').hidden = true;

        pfRenderEntries();
        pfUpdateSummary();

        // Fetch sale detail to show totals and payment history
        api(`/sale/${saleId}/detail`).then(s => {
            const totalPaid = (parseFloat(s.total) - remaining);
            document.getElementById('pfTotalVenda').textContent = money(s.total);
            document.getElementById('pfJaPago').textContent = money(totalPaid.toFixed(2));
            document.getElementById('pfRemaining').textContent = money(remaining);

            const fps = s.fiado_payments || [];
            if (fps.length > 0) {
                document.getElementById('pfHistorico').hidden = false;
                document.getElementById('pfHistoricoList').innerHTML = fps.map(fp =>
                    `<div class="pdv-detail-line pdv-history-row">
                        <span>${new Date(fp.created_at).toLocaleDateString('pt-BR')} · ${fp.payment_method.charAt(0).toUpperCase()+fp.payment_method.slice(1)}</span>
                        <strong class="pdv-success">+ ${money(fp.amount)}</strong>
                    </div>`
                ).join('');
            }
        }).catch(() => {});

        document.getElementById('payFiadoModal').classList.add('active');
    }

    function pfAddPayment(method, label) {
        // Se já existe esse método, ignora
        if (pfEntries.find(e => e.method === method)) return;
        const alreadyPaying = paymentSum(pfEntries);
        const autoAmount = Math.max(0, Math.round(payFiadoRemaining * 100) - Math.round(alreadyPaying * 100)) / 100;
        pfEntries.push({ method, label, amount: autoAmount });
        pfRenderEntries();
        pfUpdateSummary();
    }

    function pfRemoveEntry(index) {
        pfEntries.splice(index, 1);
        pfRenderEntries();
        pfUpdateSummary();
    }

    function pfUpdateEntry(index, val) {
        pfEntries[index].amount = Math.max(0, Math.round((Number(val) || 0) * 100)) / 100;
        pfUpdateSummary();
    }

    function pfRenderEntries() {
        const container = document.getElementById('pfPaymentEntries');
        if (pfEntries.length === 0) {
            container.innerHTML = '';
            return;
        }
        container.innerHTML = pfEntries.map((e, i) => `
            <div class="payment-entry">
                <span class="payment-entry-method">${e.label}</span>
                <input type="number" class="payment-entry-amount" value="${e.amount.toFixed(2)}"
                    min="0" step="0.01" oninput="pfUpdateEntry(${i}, this.value)">
                <button class="payment-entry-remove" onclick="pfRemoveEntry(${i})">
                    <i class="ph ph-x"></i>
                </button>
            </div>
        `).join('');
    }

    function pfUpdateSummary() {
        const totalPaying = paymentSum(pfEntries);
        const btn = document.getElementById('btnConfirmPayFiado');

        document.getElementById('pfSumRemaining').textContent = money(payFiadoRemaining);
        document.getElementById('pfSumPayment').textContent = money(totalPaying);

        const change = (Math.round(totalPaying * 100) - Math.round(payFiadoRemaining * 100)) / 100;
        const newBal = -change;

        const changeRow = document.getElementById('pfChangeRow');
        const remainingRow = document.getElementById('pfRemainingRow');

        if (change > 0.005) {
            changeRow.hidden = false;
            remainingRow.hidden = true;
            document.getElementById('pfSumChange').textContent = money(change);
        } else if (newBal > 0.005) {
            changeRow.hidden = true;
            remainingRow.hidden = false;
            document.getElementById('pfSumNew').textContent = money(newBal);
        } else {
            changeRow.hidden = true;
            remainingRow.hidden = true;
        }

        btn.disabled = pfEntries.length === 0 || totalPaying <= 0 || change > 0 || pfEntries.some(e => e.amount <= 0);

        // Highlight active method buttons
        document.querySelectorAll('[data-pf-method]').forEach(b => {
            const active = pfEntries.some(e => e.method === b.dataset.pfMethod);
            b.classList.toggle('active', active);
        });
    }

    function closePayFiado() {
        document.getElementById('payFiadoModal').classList.remove('active');
        payFiadoId = null;
        pfEntries = [];
    }

    async function confirmPayFiado() {
        if (pfEntries.length === 0) { showToast('Adicione ao menos uma forma de pagamento', 'danger'); return; }
        const totalPaying = paymentSum(pfEntries);
        if (totalPaying > payFiadoRemaining) { showToast('O pagamento excede o saldo em aberto.', 'danger'); return; }
        if (totalPaying <= 0) { showToast('Informe o valor a receber', 'danger'); return; }

        const btn = document.getElementById('btnConfirmPayFiado');
        btn.disabled = true;
        const originalHtml = btn.innerHTML;
        btn.innerHTML = 'Processando...';
        try {
            const res = await api(`/fiado/${payFiadoId}/pay`, 'POST', {
                payments: pfEntries.map(e => ({ method: e.method, amount: e.amount.toFixed(2) })),
                notes: document.getElementById('pfNotes').value.trim() || null,
            });
            if (res.success) {
                showToast('Pagamento registrado!', 'success');
                closePayFiado();
                loadFiado();
                loadStats();
            } else {
                showToast(res.message || 'Erro', 'danger');
            }
        } catch(e) {
            showToast(e.message, 'danger');
        } finally {
            btn.disabled = false;
            btn.innerHTML = originalHtml;
        }
    }

    // ============================================================
    // CLIENTES TAB
    // ============================================================
    let allClientes = [];

    async function loadClientesPanel() {
        const list = document.getElementById('clienteList');
        list.innerHTML = '<div class="pdv-empty"><i class="ph ph-spinner-gap"></i> Carregando…</div>';
        try {
            allClientes = await api('/customers');
            renderClientes(allClientes);
        } catch(e) {
            list.innerHTML = '<div class="pdv-empty pdv-error">Erro ao carregar</div>';
        }
    }

    function filterClientes(q) {
        if (!q) { renderClientes(allClientes); return; }
        const lq = q.toLowerCase();
        renderClientes(allClientes.filter(c =>
            c.name.toLowerCase().includes(lq) ||
            (c.cpf_cnpj || '').toLowerCase().includes(lq) ||
            (c.phone || '').includes(lq)
        ));
    }

    function renderClientes(list) {
        const container = document.getElementById('clienteList');
        if (!list.length) {
            container.innerHTML = '<div class="pdv-empty"><i class="ph ph-user-list pdv-empty-icon"></i><p>Nenhum cliente encontrado</p><button class="btn-sm primary pdv-mt" onclick="openNewCustomerDirect()">Cadastrar Primeiro Cliente</button></div>';
            return;
        }
        container.innerHTML = list.map(c => {
            const initials = c.name.trim().split(' ').map(n => n[0]).slice(0,2).join('').toUpperCase();
            const creditBal = parseFloat(c.credit_balance) || 0;
            return `
            <div class="client-card" onclick="openClienteDetail(${c.id})">
                <div class="pdv-row pdv-spaced">
                    <div class="client-avatar">${esc(initials)}</div>
                    <div class="pdv-grow">
                        <div class="pdv-name pdv-ellipsis">${esc(c.name)}</div>
                        <div class="pdv-muted">
                            ${c.cpf_cnpj ? c.cpf_cnpj + ' · ' : ''}${c.phone || 'Sem telefone'}
                        </div>
                    </div>
                    <div class="pdv-right pdv-no-shrink">
                        ${creditBal > 0 ? `<div class="pdv-muted pdv-warning pdv-strong">Fiado: ${money(creditBal)}</div>` : ''}
                        <div class="badge-sm ${c.status !== false ? 'badge-completed' : 'badge-cancelled'}">${c.status !== false ? 'Ativo' : 'Inativo'}</div>
                    </div>
                </div>
            </div>`;
        }).join('');
    }

    function openNewCustomerDirect() {
        newCustomerContext = 'clients';
        document.getElementById('newCustName').value = '';
        document.getElementById('newCustDoc').value = '';
        document.getElementById('newCustPhone').value = '';
        const emailField = document.getElementById('newCustEmail');
        const addressField = document.getElementById('newCustAddress');

        if (emailField) emailField.value = '';
        if (addressField) addressField.value = '';
        document.getElementById('newCustomerModal').classList.add('active');
        document.getElementById('newCustName').focus();
    }

    async function openClienteDetail(id) {
        document.getElementById('clienteDetailModal').classList.add('active');
        document.getElementById('clienteDetailBody').innerHTML = '<div class="pdv-empty"><i class="ph ph-spinner-gap"></i> Carregando…</div>';
        try {
            const c = await api(`/customers/${id}`);
            renderClienteDetail(c);
        } catch(e) {
            document.getElementById('clienteDetailBody').innerHTML = '<div class="pdv-error">Erro ao carregar</div>';
        }
    }

    function renderClienteDetail(c) {
        const fiado = parseFloat(c.fiado_balance) || 0;
        const sales = c.sales || [];
        document.getElementById('clienteDetailBody').innerHTML = `
            <div class="pdv-row pdv-client-header">
                <div class="client-avatar pdv-client-avatar">${esc(c.name.trim().split(' ').map(n=>n[0]).slice(0,2).join('').toUpperCase())}</div>
                <div>
                    <div class="pdv-amount">${esc(c.name)}</div>
                    <div class="pdv-muted">${c.cpf_cnpj||''} ${c.phone ? '· '+c.phone : ''} ${c.email ? '· '+c.email : ''}</div>
                </div>
            </div>
            ${fiado > 0 ? `<div class="pdv-row-between pdv-detail-balance">
                <span class="pdv-warning pdv-strong"><i class="ph ph-clock"></i> Saldo a prazo</span>
                <span class="pdv-amount pdv-warning">${money(fiado)}</span>
            </div>` : ''}
            ${c.address ? `<div class="pdv-muted pdv-mb">📍 ${esc(c.address)}</div>` : ''}
            ${c.notes ? `<div class="pdv-note">${esc(c.notes)}</div>` : ''}

            <div class="pdv-subtitle">Últimas Compras</div>
            ${sales.length ? sales.slice(0,10).map(s => `
                <div class="pdv-row-between pdv-detail-row" onclick="openSaleDetail('${s.id}')">
                    <div>
                        <span class="pdv-strong">${s.code}</span>
                        <span class="pdv-muted pdv-ml">${new Date(s.created_at).toLocaleDateString('pt-BR')}</span>
                        ${s.is_fiado ? '<span class="badge-sm badge-fiado pdv-ml">A Prazo</span>' : ''}
                        ${s.status === 'cancelled' ? '<span class="badge-sm badge-cancelled pdv-ml">Cancelada</span>' : ''}
                    </div>
                    <span class="pdv-strong pdv-primary">${money(s.total)}</span>
                </div>`).join('') : '<div class="pdv-center pdv-muted">Nenhuma compra</div>'}

            <div class="pdv-row pdv-mt">
                <button class="btn-sm primary" onclick="openEditCliente(${JSON.stringify(c).replace(/"/g,'&quot;')})"><i class="ph ph-pencil-simple"></i> Editar</button>
                ${fiado > 0 ? `<button class="btn-sm pdv-warning" onclick="switchTab('fiado');closeClienteDetail()"><i class="ph ph-clock-counter-clockwise"></i> Ver a prazo</button>` : ''}
            </div>
        `;
    }

    function closeClienteDetail() {
        document.getElementById('clienteDetailModal').classList.remove('active');
    }

    let editClienteId = null;
    function openEditCliente(c) {
        editClienteId = c.id;
        document.getElementById('editCustName').value = c.name || '';
        document.getElementById('editCustDoc').value = '';
        document.getElementById('editCustDoc').placeholder = c.has_document
            ? 'Documento já cadastrado — preencha apenas para alterar'
            : 'CPF/CNPJ';
        document.getElementById('editCustPhone').value = c.phone || '';
        document.getElementById('editCustEmail').value = c.email || '';
        document.getElementById('editCustAddress').value = c.address || '';
        document.getElementById('editCustNotes').value = c.notes || '';
        document.getElementById('editClienteModal').classList.add('active');
    }

    function closeEditCliente() {
        document.getElementById('editClienteModal').classList.remove('active');
        editClienteId = null;
    }

    async function saveEditCliente() {
        if (!editClienteId) return;
        const name = document.getElementById('editCustName').value.trim();
        if (!name) { showToast('Nome é obrigatório'); return; }
        const btn = document.getElementById('btnSaveEditCliente');
        btn.disabled = true; btn.textContent = 'Salvando...';
        try {
            const customerPayload = {
                name,
                phone: document.getElementById('editCustPhone').value.trim() || null,
                email: document.getElementById('editCustEmail').value.trim() || null,
                address: document.getElementById('editCustAddress').value.trim() || null,
                notes: document.getElementById('editCustNotes').value.trim() || null,
            };
            const changedDocument = document.getElementById('editCustDoc').value.trim();
            if (changedDocument) customerPayload.cpf_cnpj = changedDocument;
            const res = await api(`/customers/${editClienteId}`, 'PUT', customerPayload);
            if (res.success) {
                showToast('Cliente atualizado!', 'success');
                closeEditCliente();
                closeClienteDetail();
                loadClientesPanel();
                loadCustomers(); // refresh global customers list
            } else {
                showToast('Erro ao salvar');
            }
        } catch(e) {
            showToast(e.message, 'danger');
        } finally {
            btn.disabled = false; btn.textContent = 'Salvar';
        }
    }

    // ============================================================
    // HISTORY TAB
    // ============================================================
    let histPage = 1;
    let histLastMeta = null;

    async function loadHistorico(reset = false) {
        if (reset) histPage = 1;
        const list = document.getElementById('historicoList');
        list.innerHTML = '<div class="pdv-empty"><i class="ph ph-spinner-gap"></i> Carregando…</div>';

        const q = document.getElementById('histSearch').value;
        const date = document.getElementById('histDate').value;
        const status = document.getElementById('histStatus').value;

        let url = `/history-api?page=${histPage}&per_page=25`;
        if (status) url += `&status=${status}`;
        if (date) url += `&date=${date}`;

        try {
            const res = await api(url);
            let sales = res.data || [];
            histLastMeta = res.meta || res;

            // Client-side filter for search query
            if (q) {
                const lq = q.toLowerCase();
                sales = sales.filter(s =>
                    s.code.toLowerCase().includes(lq) ||
                    (s.display_name || s.customer_name || '').toLowerCase().includes(lq)
                );
            }

            renderHistorico(sales);
            renderHistPagination(res);
        } catch(e) {
            list.innerHTML = '<div class="pdv-empty pdv-error">Erro ao carregar histórico</div>';
        }
    }

    function filterHistorico() {
        loadHistorico(true);
    }

    function renderHistorico(sales) {
        const list = document.getElementById('historicoList');
        if (!sales.length) {
            list.innerHTML = '<div class="pdv-empty"><i class="ph ph-receipt pdv-empty-icon"></i><p>Nenhuma venda encontrada</p></div>';
            return;
        }

        list.innerHTML = sales.map(s => {
            const statusLabel = s.status === 'completed' ? 'Concluída' : s.status === 'cancelled' ? 'Cancelada' : 'Aberta';
            const statusClass = s.status === 'completed' ? 'badge-completed' : s.status === 'cancelled' ? 'badge-cancelled' : 'badge-fiado';
            const payments = s.payments ? s.payments.map(p => p.payment_method).map(m => m.charAt(0).toUpperCase()+m.slice(1)).join(', ') : '';
            return `
            <div class="hist-sale-card" onclick="openSaleDetail('${s.id}')">
                <div class="hist-sale-header">
                    <div class="pdv-row">
                        <span class="pdv-strong">${esc(s.code)}</span>
                        <span class="badge-sm ${statusClass}">${statusLabel}</span>
                        ${s.is_fiado ? `<span class="badge-sm badge-fiado">A Prazo</span>` : ''}
                    </div>
                    <span class="pdv-sale-total ${s.status === 'cancelled' ? 'pdv-error' : 'pdv-primary'}">${money(s.total)}</span>
                </div>
                <div class="pdv-row pdv-muted pdv-spaced">
                    <span>${esc(s.display_name || s.customer_name || 'Consumidor')}</span>
                    <span>${new Date(s.created_at).toLocaleString('pt-BR',{day:'2-digit',month:'2-digit',year:'numeric',hour:'2-digit',minute:'2-digit'})}</span>
                    ${payments ? `<span>${payments}</span>` : ''}
                </div>
                ${s.is_fiado && parseFloat(s.fiado_remaining) > 0 ?
                    `<div class="pdv-muted pdv-warning pdv-mt"><i class="ph ph-clock"></i> A prazo pendente: ${money(s.fiado_remaining)}</div>` : ''}
            </div>`;
        }).join('');
    }

    function renderHistPagination(res) {
        const pag = document.getElementById('histPagination');
        const lastPage = res.last_page || Math.ceil((res.total || 0) / 25);
        if (lastPage <= 1) { pag.innerHTML = ''; return; }

        let btns = '';
        if (histPage > 1) btns += `<button class="btn-sm" onclick="histGoPage(${histPage-1})"><i class="ph ph-arrow-left"></i> Anterior</button>`;
        btns += `<span class="pdv-muted">Pág ${histPage} de ${lastPage}</span>`;
        if (histPage < lastPage) btns += `<button class="btn-sm" onclick="histGoPage(${histPage+1})">Próxima <i class="ph ph-arrow-right"></i></button>`;
        pag.innerHTML = btns;
    }

    function histGoPage(p) {
        histPage = p;
        loadHistorico();
    }

    // ============================================================
    // SALE DETAIL MODAL
    // ============================================================
    async function openSaleDetail(id) {
        document.getElementById('saleDetailModal').classList.add('active');
        document.getElementById('saleDetailBody').innerHTML = '<div class="pdv-empty"><i class="ph ph-spinner-gap"></i> Carregando…</div>';
        try {
            const s = await api(`/sale/${id}/detail`);
            renderSaleDetail(s);
        } catch(e) {
            document.getElementById('saleDetailBody').innerHTML = '<div class="pdv-error">Erro ao carregar</div>';
        }
    }

    function renderSaleDetail(s) {
        const statusClass = s.status === 'completed' ? 'badge-completed' : s.status === 'cancelled' ? 'badge-cancelled' : 'badge-fiado';
        const statusLabel = s.status === 'completed' ? 'Concluída' : s.status === 'cancelled' ? 'Cancelada' : 'Aberta';
        const items = s.items || [];
        const payments = s.payments || [];
        const fiadoPayments = s.fiado_payments || [];
        const remaining = parseFloat(s.fiado_remaining) || 0;

        document.getElementById('saleDetailActions').innerHTML = `
            <a href="${BASE}/sale/${s.id}/receipt" target="_blank" class="btn-sm"><i class="ph ph-printer"></i> Imprimir Comprovante</a>
            ${s.is_fiado && remaining > 0 ? `<button class="btn-sm primary" onclick="closeSaleDetail();openPayFiado(${s.id},decodeURIComponent('${inlineArg(s.display_name||'Consumidor')}'),${remaining},decodeURIComponent('${inlineArg(s.code)}'))"><i class="ph ph-currency-circle-dollar"></i> Receber a prazo</button>` : ''}
            ${s.status === 'completed' ? `<button class="btn-sm danger" onclick="cancelSaleAction(${s.id})"><i class="ph ph-x"></i> Cancelar venda</button>` : ''}
        `;

        document.getElementById('saleDetailBody').innerHTML = `
            <div class="pdv-detail-header">
                <div>
                    <div class="pdv-amount">${esc(s.code)}</div>
                    <div class="pdv-muted">${new Date(s.created_at).toLocaleString('pt-BR',{dateStyle:'short',timeStyle:'short'})} · ${esc(s.display_name||s.customer_name||'Consumidor')}</div>
                    ${s.price_table_name ? `<div class="pdv-muted">Tabela: ${esc(s.price_table_name)}</div>` : ''}
                    ${s.creator ? `<div class="pdv-muted">Operador: ${esc(s.creator.display_name)}</div>` : ''}
                </div>
                <div class="pdv-detail-status">
                    <span class="badge-sm ${statusClass}">${statusLabel}</span>
                    ${s.is_fiado ? '<span class="badge-sm badge-fiado">A Prazo</span>' : ''}
                </div>
            </div>

            <!-- Items -->
            <div class="pdv-subtitle">Itens</div>
            <div class="pdv-sale-table-wrap">
            <table class="pdv-sale-table">
                <thead><tr>
                    <th>Produto</th>
                    <th>Qtd</th>
                    <th>Preço</th>
                    <th>Total</th>
                </tr></thead>
                <tbody>
                ${items.map(item => `
                    <tr>
                        <td>${item.product?.icon_url ? '<img alt="" width="24" height="24" class="pdv-product-icon" src="'+esc(item.product.icon_url)+'">' : ''}${esc(item.product ? item.product.name : 'Produto')}</td>
                        <td>${formatQty(item.quantity)} ${item.product ? esc(item.product.unit||'') : ''}</td>
                        <td>${unitPriceLabel(item.unit_price)}</td>
                        <td class="pdv-strong">${money(item.total)}</td>
                    </tr>`).join('')}
                </tbody>
            </table>
            </div>

            <!-- Totals -->
            <div class="pdv-detail-summary">
                <div class="pdv-detail-line"><span>Subtotal</span><span>${money(s.subtotal)}</span></div>
                ${parseFloat(s.discount_amount) > 0 ? `<div class="pdv-detail-line pdv-success"><span>Desconto</span><span>- ${money(s.discount_amount)}</span></div>` : ''}
                ${parseFloat(s.tax_amount) > 0 ? `<div class="pdv-detail-line"><span>Acréscimo</span><span>+ ${money(s.tax_amount)}</span></div>` : ''}
                <div class="pdv-row-between pdv-amount pdv-mt"><span>Total</span><span class="pdv-primary">${money(s.total)}</span></div>
                ${parseFloat(s.change_amount) > 0 ? `<div class="pdv-detail-line pdv-muted"><span>Troco</span><span>${money(s.change_amount)}</span></div>` : ''}
            </div>

            <!-- Payments -->
            ${payments.length ? `
            <div class="pdv-subtitle">Pagamentos</div>
            ${payments.map(p => `<div class="pdv-detail-line pdv-history-row">
                <span>${p.payment_method.charAt(0).toUpperCase()+p.payment_method.slice(1)}</span>
                <strong>${money(p.amount)}</strong>
            </div>`).join('')}` : ''}

            <!-- A Prazo info, payments history -->
            ${s.is_fiado ? `
            <div class="pdv-mt">
                <div class="pdv-subtitle">Histórico de Pagamentos (A Prazo)</div>
                ${fiadoPayments.length ? fiadoPayments.map(fp => `
                <div class="pdv-detail-line pdv-history-payment">
                    <span>${new Date(fp.created_at).toLocaleDateString('pt-BR')} · ${fp.payment_method.charAt(0).toUpperCase()+fp.payment_method.slice(1)}</span>
                    <strong class="pdv-success">+ ${money(fp.amount)}</strong>
                </div>`).join('') : '<div class="pdv-muted">Nenhum pagamento de fiado registrado</div>'}
                ${remaining > 0 ? `<div class="pdv-row-between pdv-mt pdv-warning pdv-strong"><span><i class="ph ph-clock pdv-mt pdv-success pdv-strong"></i> Saldo restante</span><span>${money(remaining)}</span></div>` : `<div><i class="ph ph-check-circle"></i> A prazo quitado</div>`}
            </div>` : ''}

            <!-- Notes & Cancellation -->
            ${s.notes ? `<div class="pdv-note"><i class="ph ph-note"></i> ${esc(s.notes)}</div>` : ''}
            ${s.status === 'cancelled' ? `<div class="pdv-cancellation">
                <strong class="pdv-error"><i class="ph ph-x-circle"></i> Cancelada</strong>
                ${s.cancellation_reason ? `<div class="pdv-muted">${esc(s.cancellation_reason)}</div>` : ''}
                ${s.cancelled_at ? `<div class="pdv-muted">em ${new Date(s.cancelled_at).toLocaleString('pt-BR',{dateStyle:'short',timeStyle:'short'})}</div>` : ''}
            </div>` : ''}
        `;
    }

    function closeSaleDetail() {
        document.getElementById('saleDetailModal').classList.remove('active');
    }

    // Cancel sale from detail
    let cancelSaleId = null;
    function cancelSaleAction(id) {
        cancelSaleId = id;
        document.getElementById('cancelSaleModal').classList.add('active');
        document.getElementById('cancelReason').value = '';
        document.getElementById('cancelReason').focus();
    }

    function closeCancelModal() {
        document.getElementById('cancelSaleModal').classList.remove('active');
        cancelSaleId = null;
    }

    async function confirmCancelSale() {
        const reason = document.getElementById('cancelReason').value.trim();
        if (!reason) { showToast('Informe o motivo'); return; }
        const btn = document.getElementById('btnConfirmCancel');
        btn.disabled = true; btn.textContent = 'Cancelando...';
        try {
            const res = await api(`/sale/${cancelSaleId}/cancel`, 'POST', { reason });
            if (res.success) {
                showToast('Venda cancelada', 'success');
                closeCancelModal();
                closeSaleDetail();
                loadHistorico();
                loadStats();
            } else {
                showToast(res.message || 'Erro', 'danger');
            }
        } catch(e) {
            showToast(e.message, 'danger');
        } finally {
            btn.disabled = false; btn.textContent = 'Confirmar Cancelamento';
        }
    }

    </script>

    <!-- MODAL: RECEBER A PRAZO -->
    <div class="modal-overlay" id="payFiadoModal">
        <div class="modal pdv-pay-modal" role="dialog" aria-modal="true" aria-labelledby="payFiadoModalTitle">
            <div class="modal-header">
                <div>
                    <h2 id="payFiadoModalTitle">Receber Pagamento — A Prazo</h2>
                    <div class="pdv-muted" id="pfClientName"></div>
                </div>
                <button class="modal-close" type="button" aria-label="Fechar" onclick="closePayFiado()"><i class="ph ph-x"></i></button>
            </div>
            <div class="modal-body">

                <!-- Resumo da dívida -->
                <div class="pdv-metrics">
                    <div class="pdv-metric">
                        <div class="pdv-subtitle">Venda Total</div>
                        <div class="pdv-sale-total" id="pfTotalVenda">—</div>
                    </div>
                    <div class="pdv-metric pdv-success">
                        <div class="pdv-subtitle">Já Pago</div>
                        <div class="pdv-sale-total pdv-success" id="pfJaPago">—</div>
                    </div>
                    <div class="pdv-metric pdv-warning">
                        <div class="pdv-subtitle">Saldo Devedor</div>
                        <div class="pdv-amount pdv-warning" id="pfRemaining">—</div>
                    </div>
                </div>

                <!-- Histórico de pagamentos anteriores -->
                <div id="pfHistorico" class="pdv-mb" hidden>
                    <div class="pdv-subtitle">Pagamentos Anteriores</div>
                    <div id="pfHistoricoList"></div>
                </div>

                <!-- Formas de Pagamento -->
                <div class="form-group">
                    <label class="form-label">Formas de Pagamento</label>
                    <div class="payment-methods-grid" id="pfMethodGrid">
                        <button type="button" class="payment-method-btn" data-pf-method="dinheiro" onclick="pfAddPayment('dinheiro','Dinheiro')">
                            <i class="ph ph-money"></i>
                            Dinheiro
                        </button>
                        <button type="button" class="payment-method-btn" data-pf-method="pix" onclick="pfAddPayment('pix','PIX')">
                            <i class="ph ph-qr-code"></i>
                            PIX
                        </button>
                        <button type="button" class="payment-method-btn" data-pf-method="cartao" onclick="pfAddPayment('cartao','Cartão')">
                            <i class="ph ph-credit-card"></i>
                            Cartão
                        </button>
                        <button type="button" class="payment-method-btn" data-pf-method="transferencia" onclick="pfAddPayment('transferencia','Transferência')">
                            <i class="ph ph-bank"></i>
                            Transferência
                        </button>
                        <button type="button" class="payment-method-btn" data-pf-method="cheque" onclick="pfAddPayment('cheque','Cheque')">
                            <i class="ph ph-note"></i>
                            Cheque
                        </button>
                        <button type="button" class="payment-method-btn" data-pf-method="outro" onclick="pfAddPayment('outro','Outro')">
                            <i class="ph ph-plus-circle"></i>
                            Outro
                        </button>
                    </div>
                </div>

                <!-- Lista de entradas de pagamento -->
                <div id="pfPaymentEntries"></div>

                <!-- Observações -->
                <div class="form-group">
                    <label class="form-label">Observações</label>
                    <input type="text" class="form-input" id="pfNotes" placeholder="Opcional...">
                </div>

                <!-- Resumo -->
                <div class="payment-summary" id="pfSummary">
                    <div class="payment-summary-row total">
                        <span>Saldo Devedor</span>
                        <span id="pfSumRemaining">R$ 0,00</span>
                    </div>
                    <div class="payment-summary-row">
                        <span>Total Recebendo</span>
                        <span id="pfSumPayment">R$ 0,00</span>
                    </div>
                    <div class="payment-summary-row" id="pfChangeRow" hidden>
                        <span>Acima do saldo</span>
                        <span class="change" id="pfSumChange">R$ 0,00</span>
                    </div>
                    <div class="payment-summary-row" id="pfRemainingRow" hidden>
                        <span>Saldo Restante</span>
                        <span class="remaining" id="pfSumNew">R$ 0,00</span>
                    </div>
                </div>

            </div>
            <div class="modal-footer">
                <button class="btn-pdv pdv-secondary-button" onclick="closePayFiado()">Cancelar</button>
                <button class="btn-pdv btn-pay" id="btnConfirmPayFiado" onclick="confirmPayFiado()" disabled>
                    <i class="ph ph-check"></i>
                    Confirmar Recebimento
                </button>
            </div>
        </div>
    </div>

    <!-- MODAL: DETALHE DA VENDA -->
    <div class="modal-overlay" id="saleDetailModal">
        <div class="modal pdv-sale-modal" role="dialog" aria-modal="true" aria-labelledby="saleDetailModalTitle">
            <div class="modal-header">
                <h2 id="saleDetailModalTitle">Detalhes da Venda</h2>
                <button class="modal-close" type="button" aria-label="Fechar" onclick="closeSaleDetail()"><i class="ph ph-x"></i></button>
            </div>
            <div class="modal-body" id="saleDetailBody"></div>
            <div class="modal-footer" id="saleDetailActions"></div>
        </div>
    </div>

    <!-- MODAL: DETALHE DO CLIENTE -->
    <div class="modal-overlay" id="clienteDetailModal">
        <div class="modal pdv-client-modal" role="dialog" aria-modal="true" aria-labelledby="clienteDetailModalTitle">
            <div class="modal-header">
                <h2 id="clienteDetailModalTitle">Ficha do Cliente</h2>
                <button class="modal-close" type="button" aria-label="Fechar" onclick="closeClienteDetail()"><i class="ph ph-x"></i></button>
            </div>
            <div class="modal-body" id="clienteDetailBody"></div>
        </div>
    </div>

    <!-- MODAL: EDITAR CLIENTE -->
    <div class="modal-overlay" id="editClienteModal">
        <div class="modal pdv-edit-modal" role="dialog" aria-modal="true" aria-labelledby="editClienteModalTitle">
            <div class="modal-header">
                <h2 id="editClienteModalTitle">Editar Cliente</h2>
                <button class="modal-close" type="button" aria-label="Fechar" onclick="closeEditCliente()"><i class="ph ph-x"></i></button>
            </div>
            <div class="modal-body">
                <div class="form-group"><label class="form-label">Nome *</label><input type="text" class="form-input" id="editCustName"></div>
                <div class="form-row">
                    <div class="form-group"><label class="form-label">CPF/CNPJ</label><input type="text" class="form-input" id="editCustDoc"></div>
                    <div class="form-group"><label class="form-label">Telefone</label><input type="text" class="form-input" id="editCustPhone"></div>
                </div>
                <div class="form-group"><label class="form-label">E-mail</label><input type="email" class="form-input" id="editCustEmail"></div>
                <div class="form-group"><label class="form-label">Endereço</label><input type="text" class="form-input" id="editCustAddress"></div>
                <div class="form-group"><label class="form-label">Observações</label><textarea class="form-input" id="editCustNotes" rows="2"></textarea></div>
            </div>
            <div class="modal-footer">
                <button class="btn-pdv pdv-secondary-button" onclick="closeEditCliente()">Cancelar</button>
                <button class="btn-pdv btn-pay" id="btnSaveEditCliente" onclick="saveEditCliente()">Salvar</button>
            </div>
        </div>
    </div>

    <!-- MODAL: CANCELAR VENDA -->
    <div class="modal-overlay" id="cancelSaleModal">
        <div class="modal pdv-small-modal" role="dialog" aria-modal="true" aria-labelledby="cancelSaleModalTitle">
            <div class="modal-header">
                <h2 id="cancelSaleModalTitle">Cancelar Venda</h2>
                <button class="modal-close" type="button" aria-label="Fechar" onclick="closeCancelModal()"><i class="ph ph-x"></i></button>
            </div>
            <div class="modal-body">
                <div class="pdv-error pdv-mb"><i class="ph ph-warning"></i> Esta ação cancela a venda e retorna os itens ao estoque.</div>
                <div class="form-group">
                    <label class="form-label">Motivo do Cancelamento *</label>
                    <textarea class="form-input" id="cancelReason" rows="3" placeholder="Descreva o motivo..."></textarea>
                </div>
            </div>
            <div class="modal-footer">
                <button class="btn-pdv pdv-secondary-button" onclick="closeCancelModal()">Voltar</button>
                <button class="btn-pdv pdv-danger-button" id="btnConfirmCancel" onclick="confirmCancelSale()">Confirmar Cancelamento</button>
            </div>
        </div>
    </div>
</body>
</html>
