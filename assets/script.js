// Estado global da aplicação
const state = {
  spaces: [],
  filteredSpaces: [],
  stats: null,
  filters: {
    municipio: '',
    area: '',
    dataCriacao: ''
  },
  currentPage: 1,
  itemsPerPage: 100
};

// Configuração da API
const API_BASE = '/api';

// Inicialização quando o DOM estiver carregado
document.addEventListener('DOMContentLoaded', () => {
  initializeEventListeners();
  loadInitialData();
});

// Event listeners
function initializeEventListeners() {
  const syncBtn = document.getElementById('syncBtn');
  const exportBtn = document.getElementById('exportBtn');
  const filterMunicipio = document.getElementById('filterMunicipio');
  const filterArea = document.getElementById('filterArea');

  if (syncBtn) {
    syncBtn.addEventListener('click', syncData);
  }

  if (exportBtn) {
    exportBtn.addEventListener('click', exportToCSV);
  }

  if (filterMunicipio) {
    filterMunicipio.addEventListener('change', (e) => {
      state.filters.municipio = e.target.value;
      loadSpaces();
    });
  }

  if (filterArea) {
    filterArea.addEventListener('change', (e) => {
      state.filters.area = e.target.value;
      loadSpaces();
    });
  }

  const filterDataCriacao = document.getElementById('filterDataCriacao');
  if (filterDataCriacao) {
    filterDataCriacao.addEventListener('change', (e) => {
      state.filters.dataCriacao = e.target.value;
      loadSpaces();
    });
  }
}

// Carrega dados iniciais
async function loadInitialData() {
  try {
    await Promise.all([
      loadStats(),
      loadSpaces()
    ]);
  } catch (error) {
    console.error('Erro ao carregar dados iniciais:', error);
    showError('Erro ao carregar dados. Tente novamente.');
  }
}

// Carrega estatísticas da API
async function loadStats() {
  try {
    const response = await fetch(`${API_BASE}/stats.php?_t=${Date.now()}`);
    if (!response.ok) throw new Error('Erro ao carregar estatísticas');
    
    const result = await response.json();
    if (!result.success) throw new Error(result.message || 'Erro desconhecido');
    
    console.log('Stats carregadas:', result);
    state.stats = result;
    updateStatsUI();
    updateChart();
    updateFilters();
    updateSyncInfo();
  } catch (error) {
    console.error('Erro ao carregar estatísticas:', error);
    throw error;
  }
}

// Carrega espaços da API
async function loadSpaces() {
  try {
    const params = new URLSearchParams({
      page: state.currentPage,
      limit: state.itemsPerPage,
      _t: Date.now()
    });

    if (state.filters.municipio) {
      params.append('municipio', state.filters.municipio);
    }

    if (state.filters.area) {
      params.append('area', state.filters.area);
    }

    if (state.filters.dataCriacao) {
      params.append('data_criacao', state.filters.dataCriacao);
    }

    const response = await fetch(`${API_BASE}/espacos.php?${params}`);
    if (!response.ok) throw new Error('Erro ao carregar espaços');
    
    const result = await response.json();
    if (!result.success) throw new Error(result.message || 'Erro desconhecido');
    
    console.log('Espaços carregados:', {
      data: result.data.length,
      pagination: result.pagination
    });
    
    state.spaces = result.data;
    state.filteredSpaces = result.data;
    
    console.log('State atualizado:', {
      spaces: state.spaces.length,
      filteredSpaces: state.filteredSpaces.length
    });
    
    updateTable();
    updateTableCount(result.pagination?.total || result.data.length);
  } catch (error) {
    console.error('Erro ao carregar espaços:', error);
    throw error;
  }
}

// Sincroniza dados com a API externa
async function syncData() {
  const syncBtn = document.getElementById('syncBtn');
  if (!syncBtn) return;

  const originalContent = syncBtn.innerHTML;
  
  try {
    // Desabilita botão e mostra loading
    syncBtn.disabled = true;
    syncBtn.innerHTML = `
      <svg class="animate-spin w-4 h-4" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
        <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
        <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
      </svg>
      <span class="text-sm font-medium">Sincronizando...</span>
    `;

    const response = await fetch(`${API_BASE}/sync.php`, {
      method: 'POST'
    });
    
    if (!response.ok) {
      if (response.status === 409) {
        throw new Error('Já existe uma sincronização em andamento');
      }
      throw new Error('Erro ao sincronizar dados');
    }
    
    const result = await response.json();
    if (!result.success) throw new Error(result.message || 'Erro ao sincronizar');
    
    // Mostra resultado
    showSuccess(`Sincronização concluída! ${result.data.novos} novos, ${result.data.atualizados} atualizados.`);
    
    // Recarrega dados
    await loadInitialData();
    
  } catch (error) {
    console.error('Erro na sincronização:', error);
    showError(error.message || 'Erro ao sincronizar dados');
  } finally {
    // Restaura botão
    syncBtn.disabled = false;
    syncBtn.innerHTML = originalContent;
  }
}

// Atualiza estatísticas na UI
function updateStatsUI() {
  if (!state.stats) return;

  const { geral, areas, municipios, last_sync } = state.stats;

  // Atualiza cards
  document.getElementById('totalSpaces').textContent = geral.total_espacos.toLocaleString('pt-BR');
  document.getElementById('totalMunicipios').textContent = geral.total_municipios.toLocaleString('pt-BR');
  document.getElementById('totalAreas').textContent = geral.total_areas.toLocaleString('pt-BR');
  document.getElementById('totalAccessibility').textContent = geral.total_acessibilidade.toLocaleString('pt-BR');
}

// Atualiza informações de sincronização
function updateSyncInfo() {
  if (!state.stats?.last_sync || !state.stats?.geral) return;

  const { ultima_sincronizacao } = state.stats.last_sync;
  const total_processado = state.stats.geral.total_espacos; // Usar total real do banco
  
  if (ultima_sincronizacao) {
    const lastSyncDate = new Date(ultima_sincronizacao);
    const now = new Date();
    const diffMs = now - lastSyncDate;
    const diffHours = Math.floor(diffMs / (1000 * 60 * 60));
    const diffMinutes = Math.floor((diffMs % (1000 * 60 * 60)) / (1000 * 60));

    let timeText = '';
    if (diffHours > 0) {
      timeText = `Há ${diffHours}h`;
      if (diffMinutes > 0) timeText += ` ${diffMinutes}m`;
    } else if (diffMinutes > 0) {
      timeText = `Há ${diffMinutes}m`;
    } else {
      timeText = 'Agora mesmo';
    }

    const lastSyncEl = document.getElementById('lastSync');
    if (lastSyncEl) lastSyncEl.textContent = timeText;

    // Próxima sincronização (estimativa de 6 horas)
    const nextSync = new Date(lastSyncDate.getTime() + 6 * 60 * 60 * 1000);
    const nextDiffMs = nextSync - now;
    if (nextDiffMs > 0) {
      const nextHours = Math.floor(nextDiffMs / (1000 * 60 * 60));
      const nextMinutes = Math.floor((nextDiffMs % (1000 * 60 * 60)) / (1000 * 60));
      const nextSyncEl = document.getElementById('nextSync');
      if (nextSyncEl) nextSyncEl.textContent = `Próxima em ${nextHours}h ${nextMinutes}m`;
    }
  }

  // Atualiza contador de sincronização (100% pois já temos todos os dados do banco)
  const syncCountEl = document.getElementById('syncCount');
  if (syncCountEl && total_processado) {
    syncCountEl.textContent = `${total_processado.toLocaleString('pt-BR')} / ${total_processado.toLocaleString('pt-BR')}`;
  }

  // Atualiza barra de progresso (100% pois dados já estão no banco)
  const progressBar = document.getElementById('progressBar');
  const progressText = document.getElementById('progressText');
  if (progressBar && progressText && total_processado) {
    progressBar.style.width = '100%';
    progressText.textContent = `${total_processado.toLocaleString('pt-BR')} espaços sincronizados (100% completo)`;
  }
}

// Atualiza gráfico
function updateChart() {
  if (!state.stats?.areas) return;

  const chartContainer = document.getElementById('chartContainer');
  if (!chartContainer) {
    console.error('chartContainer não encontrado');
    return;
  }

  // Pega as top 10 áreas
  const topAreas = state.stats.areas
    .sort((a, b) => b.total - a.total)
    .slice(0, 10);

  const maxCount = Math.max(...topAreas.map(a => a.total));
  const containerHeight = 200;
  
  chartContainer.innerHTML = topAreas
    .map(({ area, total }) => {
      const heightPx = maxCount > 0 ? Math.max((total / maxCount) * containerHeight, 30) : 30;
      return `
        <div style="flex: 1; display: flex; flex-direction: column; align-items: center;">
          <div style="display: flex; align-items: flex-end; justify-content: center; height: ${containerHeight}px; width: 100%;">
            <div style="position: relative; width: 64px; height: ${heightPx}px; background: linear-gradient(180deg, rgba(59, 130, 246, 0.1) 0%, rgba(59, 130, 246, 0.3) 100%); border-radius: 8px 8px 0 0; box-shadow: 0 0 20px rgba(59, 130, 246, 0.3);">
              <div style="position: absolute; bottom: 0; left: 0; right: 0; height: 100%; background: linear-gradient(to top, rgb(59, 130, 246) 0%, rgba(59, 130, 246, 0.7) 100%); border-radius: 8px 8px 0 0;"></div>
            </div>
          </div>
          <span style="font-size: 0.75rem; color: rgb(148, 163, 184); text-align: center; max-width: 80px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; margin-top: 8px; margin-bottom: 4px;" title="${area}">${area}</span>
          <span style="font-size: 0.75rem; font-family: monospace; color: rgb(59, 130, 246); font-weight: 600;">${total}</span>
        </div>
      `;
    })
    .join('');
}

// Atualiza tabela
function updateTable() {
  const tableBody = document.getElementById('tableBody');
  if (!tableBody) {
    console.error('tableBody não encontrado');
    return;
  }
  
  console.log('Renderizando tabela com', state.filteredSpaces.length, 'espaços');

  if (state.filteredSpaces.length === 0) {
    tableBody.innerHTML = `
      <tr>
        <td colspan="9" class="px-6 py-12 text-center text-muted-foreground">
          Nenhum espaço encontrado
        </td>
      </tr>
    `;
    return;
  }

  tableBody.innerHTML = state.filteredSpaces
    .map(space => {
      const initials = space.nome ? space.nome.substring(0, 2).toUpperCase() : 'EC';
      const areas = space.areas ? space.areas.split(',').map(a => a.trim()) : [];
      const descricao = space.descricao || '-';
      const descricaoTruncated = descricao.length > 80 ? descricao.substring(0, 80) + '...' : descricao;
      
      return `
      <tr class="hover:bg-muted/20 transition-colors">
        <td class="px-6 py-4">
          <div class="flex items-center gap-3">
            <div class="w-10 h-10 rounded-lg bg-primary/10 flex items-center justify-center text-primary font-semibold">
              ${initials}
            </div>
            <div>
              <p class="font-medium text-foreground">${space.nome || 'Sem nome'}</p>
              <p class="text-xs text-muted-foreground">ID: ${space.external_id || space.id}</p>
            </div>
          </div>
        </td>
        <td class="px-6 py-4 text-sm text-foreground max-w-xs">
          <span title="${descricao}">${descricaoTruncated}</span>
        </td>
        <td class="px-6 py-4">
          ${areas.length > 0 ? areas.slice(0, 2).map(area => `
            <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-primary/10 text-primary mb-1 mr-1">
              ${area}
            </span>
          `).join('') : '<span class="text-xs text-muted-foreground">-</span>'}
          ${areas.length > 2 ? `<span class="text-xs text-muted-foreground">+${areas.length - 2}</span>` : ''}
        </td>
        <td class="px-6 py-4 text-sm text-foreground">${space.endereco || '-'}</td>
        <td class="px-6 py-4 text-sm text-foreground">${space.municipio || '-'}</td>
        <td class="px-6 py-4 text-sm text-foreground">${space.cep || '-'}</td>
        <td class="px-6 py-4 text-sm text-foreground">${space.telefone || '-'}</td>
        <td class="px-6 py-4 text-sm">
          ${space.site ? `<a href="${space.site}" target="_blank" class="text-primary hover:underline text-xs" title="${space.site}">Acessar</a>` : '<span class="text-foreground">-</span>'}
        </td>
        <td class="px-6 py-4">
          <a href="https://mapacultural.secult.ce.gov.br/espaco/${space.external_id}" target="_blank" class="text-primary hover:underline text-sm font-medium">
            Ver detalhes
          </a>
        </td>
      </tr>
    `;
    })
    .join('');
}

// Atualiza contador da tabela
function updateTableCount(total) {
  const tableCountEl = document.getElementById('tableCount');
  if (tableCountEl) {
    tableCountEl.textContent = total.toLocaleString('pt-BR');
  }
}

// Atualiza filtros
function updateFilters() {
  if (!state.stats) return;

  const filterMunicipio = document.getElementById('filterMunicipio');
  const filterArea = document.getElementById('filterArea');

  if (filterMunicipio && state.stats.municipios) {
    const municipios = state.stats.municipios.sort((a, b) => a.municipio.localeCompare(b.municipio));
    filterMunicipio.innerHTML = `
      <option value="">Todos os municípios (${municipios.length})</option>
      ${municipios.map(m => `<option value="${m.municipio}">${m.municipio} (${m.total})</option>`).join('')}
    `;
  }

  if (filterArea && state.stats.areas) {
    const areas = state.stats.areas.sort((a, b) => a.area.localeCompare(b.area));
    filterArea.innerHTML = `
      <option value="">Todas as áreas (${areas.length})</option>
      ${areas.map(a => `<option value="${a.area}">${a.area} (${a.total})</option>`).join('')}
    `;
  }
}

// Exporta para CSV
function exportToCSV() {
  if (state.filteredSpaces.length === 0) {
    showError('Nenhum dado para exportar');
    return;
  }

  const headers = ['ID Mapas', 'Nome', 'Município', 'Áreas de Atuação', 'Acessibilidade', 'Espaço Pai'];
  const rows = state.filteredSpaces.map(space => [
    space.external_id || space.id,
    `"${(space.nome || '').replace(/"/g, '""')}"`,
    space.municipio || '',
    `"${(space.areas || '').replace(/"/g, '""')}"`,
    (space.acessibilidade === 1 || space.acessibilidade === '1') ? 'Sim' : 'Não',
    `"${(space.parent_nome || '').replace(/"/g, '""')}"`
  ]);

  const csv = [headers, ...rows].map(row => row.join(',')).join('\n');
  const blob = new Blob(['\ufeff' + csv], { type: 'text/csv;charset=utf-8;' });
  const link = document.createElement('a');
  const filename = state.filters.municipio || state.filters.area 
    ? `espacos-culturais-filtrado-${new Date().toISOString().split('T')[0]}.csv`
    : `espacos-culturais-${new Date().toISOString().split('T')[0]}.csv`;
  
  link.href = URL.createObjectURL(blob);
  link.download = filename;
  link.click();
  
  showSuccess('Arquivo CSV exportado com sucesso!');
}

// Mostra mensagem de sucesso
function showSuccess(message) {
  // Implementação simples - pode ser melhorada com toast/notification library
  console.log('✅ Sucesso:', message);
  alert(message);
}

// Mostra mensagem de erro
function showError(message) {
  // Implementação simples - pode ser melhorada com toast/notification library
  console.error('❌ Erro:', message);
  alert(message);
}
