// app.js
// Lógica de frontend para o Sistema de Controle de Efetivo

document.addEventListener('DOMContentLoaded', () => {
    const statusSelects = document.querySelectorAll('.status-select[data-militar-id]');
    const saveCallBtn = document.getElementById('saveCallBtn');
    const dateInput = document.getElementById('dateInput');
    
    // Função para atualizar a cor do select com base no valor selecionado
    const updateSelectColor = (select) => {
        const val = select.value.toLowerCase();
        
        // Remover classes de cores anteriores
        select.className = 'status-select';
        
        if (['p', 'ea', 'ho', 'o', 'pa', 'pb'].includes(val)) {
            select.classList.add('p'); // Presentes
        } else if (['a', 'fa', 'fb'].includes(val)) {
            select.classList.add('a'); // Ausentes / Faltas
        } else if (['f'].includes(val)) {
            select.classList.add('f'); // Férias
        } else if (['dm', 'ins', 'lpm'].includes(val)) {
            select.classList.add('dm'); // Dispensas/Instalação
        } else if (['sv', 'ssv', 'fs', 'twr'].includes(val)) {
            select.classList.add('sv'); // Serviços/Folgas/TWR
        } else if (['c', 'm'].includes(val)) {
            select.classList.add('c'); // Cursos/Missões
        }
    };

    // Aplicar a cor a todos os selects carregados
    statusSelects.forEach(select => {
        updateSelectColor(select);
        select.addEventListener('change', () => updateSelectColor(select));
    });

    let redirectingToLogin = false;
    const handleUnauthorized = (message) => {
        const msg = message || 'Sua sessão expirou por inatividade. Redirecionando para o login...';
        showToast(msg, 'error');
        if (!redirectingToLogin) {
            redirectingToLogin = true;
            setTimeout(() => {
                window.location.href = 'login.php?error=' + encodeURIComponent('Sua sessão expirou por inatividade. Faça login novamente.');
            }, 1500);
        }
    };

    const apiFetchJson = async (url, options = {}) => {
        const res = await fetch(url, options);
        let data = {};
        try {
            data = await res.json();
        } catch (_) {
            data = {};
        }
        if (res.status === 401) {
            handleUnauthorized(data.message);
            return null;
        }
        return data;
    };

    // Enviar dados da chamada via AJAX
    if (saveCallBtn) {
        saveCallBtn.addEventListener('click', () => {
            const date = dateInput.value;
            if (!date) {
                showToast('Por favor, selecione uma data válida.', 'error');
                return;
            }

            const presencas = {};
            statusSelects.forEach(select => {
                const militarId = select.dataset.militarId;
                if (militarId) {
                    presencas[militarId] = select.value;
                }
            });

            // Desabilitar botão para evitar cliques duplicados
            saveCallBtn.disabled = true;
            const originalContent = saveCallBtn.innerHTML;
            saveCallBtn.innerHTML = `
                <svg class="animate-spin" width="20" height="20" fill="none" viewBox="0 0 24 24" style="animation: spin 1s linear infinite; margin-right: 8px;">
                    <circle cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4" style="opacity: 0.25;"></circle>
                    <path fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
                </svg> Salvando...`;

            apiFetchJson('api.php?action=save_call', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json'
                },
                body: JSON.stringify({ date, presencas })
            })
            .then(data => {
                if (!data) return;
                if (data.success) {
                    showToast(data.message, 'success');
                } else {
                    showToast(data.message || data.error || 'Erro desconhecido ao salvar.', 'error');
                }
            })
            .catch(err => {
                console.error(err);
                showToast('Erro de rede ao salvar a chamada.', 'error');
            })
            .finally(() => {
                saveCallBtn.disabled = false;
                saveCallBtn.innerHTML = originalContent;
            });
        });
    }

    // Lançamento de indisponibilidade por período
    const periodForm = document.getElementById('periodForm');
    if (periodForm) {
        periodForm.addEventListener('submit', (e) => {
            e.preventDefault();
            
            const militarId = document.getElementById('periodMilitar').value;
            const status = document.getElementById('periodStatus').value;
            const dateStart = document.getElementById('periodInicio').value;
            const dateEnd = document.getElementById('periodFim').value;
            
            const btn = document.getElementById('btnLaunchPeriod');
            btn.disabled = true;
            const originalText = btn.innerText;
            btn.innerText = 'Gravando...';
            
            apiFetchJson('api.php?action=save_period', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json'
                },
                body: JSON.stringify({ 
                    militar_id: militarId, 
                    status, 
                    date_start: dateStart, 
                    date_end: dateEnd 
                })
            })
            .then(data => {
                if (!data) return;
                if (data.success) {
                    showToast(data.message, 'success');
                    periodForm.reset();
                    // Recarregar a página para atualizar o status do militar na data atual
                    setTimeout(() => {
                        window.location.reload();
                    }, 1500);
                } else {
                    showToast(data.message || data.error || 'Erro ao lançar período.', 'error');
                }
            })
            .catch(err => {
                console.error(err);
                showToast('Erro de rede ao salvar período.', 'error');
            })
            .finally(() => {
                btn.disabled = false;
                btn.innerText = originalText;
            });
        });
    }

    // Função auxiliar para exibir Toast Notifications na tela
    const showToast = (message, type = 'success') => {
        // Remover toas anterior se existir
        const existingToast = document.querySelector('.toast-notification');
        if (existingToast) {
            existingToast.remove();
        }

        const toast = document.createElement('div');
        toast.className = `toast-notification ${type}`;
        toast.style.cssText = `
            position: fixed;
            bottom: 30px;
            left: 30px;
            background-color: ${type === 'success' ? '#2F855A' : '#C53030'};
            color: white;
            padding: 15px 25px;
            border-radius: 8px;
            box-shadow: 0 10px 15px -3px rgba(0, 0, 0, 0.2);
            z-index: 1000;
            font-weight: 600;
            display: flex;
            align-items: center;
            gap: 10px;
            opacity: 0;
            transform: translateY(20px);
            transition: all 0.3s cubic-bezier(0.175, 0.885, 0.32, 1.275);
        `;

        const icon = type === 'success' 
            ? `<svg width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>`
            : `<svg width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"></path></svg>`;

        toast.innerHTML = `${icon} <span>${message}</span>`;
        document.body.appendChild(toast);

        // Animação de entrada
        setTimeout(() => {
            toast.style.opacity = '1';
            toast.style.transform = 'translateY(0)';
        }, 50);

        // Animação de saída
        setTimeout(() => {
            toast.style.opacity = '0';
            toast.style.transform = 'translateY(20px)';
            setTimeout(() => toast.remove(), 300);
        }, 4000);
    };

    // Modal de Dias Sem Expediente / Feriados (Apenas Admin)
    const noExpModal = document.getElementById('noExpedienteModal');
    const openNoExpBtn = document.getElementById('openNoExpedienteModalBtn');
    const closeNoExpBtn = document.getElementById('closeNoExpedienteModalBtn');
    const cancelNoExpBtn = document.getElementById('cancelNoExpedienteBtn');
    const noExpForm = document.getElementById('noExpedienteForm');
    const noExpList = document.getElementById('noExpedienteList');

    const escapeHtml = (str) => {
        const div = document.createElement('div');
        div.textContent = str ?? '';
        return div.innerHTML;
    };

    const loadNoExpedienteList = () => {
        if (!noExpList) return;
        noExpList.innerHTML = '<div style="color: var(--text-muted); font-size: 0.88rem;">Carregando registros...</div>';
        apiFetchJson('api.php?action=list_no_expediente')
            .then(data => {
                if (!data) return;
                if (!data.success) {
                    noExpList.innerHTML = `<div style="color: var(--danger); font-size: 0.88rem;">${escapeHtml(data.message || 'Erro ao carregar.')}</div>`;
                    return;
                }
                if (!data.data || data.data.length === 0) {
                    noExpList.innerHTML = '<div style="color: var(--text-muted); font-size: 0.88rem;">Nenhum dia sem expediente registrado ainda.</div>';
                    return;
                }
                noExpList.innerHTML = data.data.map(item => `
                    <div class="holiday-list-item">
                        <div>
                            <strong>${escapeHtml(item.data_fmt)}</strong>
                            <span class="holiday-item-badge">${escapeHtml(item.status)} - ${escapeHtml(item.status_desc)}</span>
                            ${item.descricao ? `<span style="color: var(--text-muted); margin-left: 8px;">${escapeHtml(item.descricao)}</span>` : ''}
                        </div>
                        <button type="button" class="btn-remove-holiday" data-id="${item.id}" data-date="${escapeHtml(item.data_fmt)}">Remover</button>
                    </div>
                `).join('');

                noExpList.querySelectorAll('.btn-remove-holiday').forEach(btn => {
                    btn.addEventListener('click', () => {
                        const id = btn.dataset.id;
                        const dtFmt = btn.dataset.date;
                        if (!confirm(`Remover o registro de dia sem expediente em ${dtFmt} e limpar os lançamentos dessa sigla nesta data?`)) return;
                        btn.disabled = true;
                        apiFetchJson('api.php?action=delete_no_expediente', {
                            method: 'POST',
                            headers: { 'Content-Type': 'application/json' },
                            body: JSON.stringify({ id: Number(id), limpar_presencas: true })
                        })
                        .then(resp => {
                            if (!resp) return;
                            if (resp.success) {
                                showToast(resp.message, 'success');
                                loadNoExpedienteList();
                                setTimeout(() => window.location.reload(), 1200);
                            } else {
                                showToast(resp.message || 'Erro ao remover.', 'error');
                                btn.disabled = false;
                            }
                        })
                        .catch(() => {
                            showToast('Erro de rede ao remover registro.', 'error');
                            btn.disabled = false;
                        });
                    });
                });
            })
            .catch(() => {
                noExpList.innerHTML = '<div style="color: var(--danger); font-size: 0.88rem;">Erro de rede ao carregar registros.</div>';
            });
    };

    const closeNoExpModal = () => {
        if (noExpModal) {
            noExpModal.classList.remove('show');
            noExpModal.setAttribute('aria-hidden', 'true');
        }
    };

    if (openNoExpBtn && noExpModal) {
        openNoExpBtn.addEventListener('click', () => {
            noExpModal.classList.add('show');
            noExpModal.setAttribute('aria-hidden', 'false');
            loadNoExpedienteList();
        });
    }
    if (closeNoExpBtn) closeNoExpBtn.addEventListener('click', closeNoExpModal);
    if (cancelNoExpBtn) cancelNoExpBtn.addEventListener('click', closeNoExpModal);
    if (noExpModal) {
        noExpModal.addEventListener('click', (e) => {
            if (e.target === noExpModal) closeNoExpModal();
        });
    }

    if (noExpForm) {
        noExpForm.addEventListener('submit', (e) => {
            e.preventDefault();
            const dateStart = document.getElementById('holInicio').value;
            const dateEnd = document.getElementById('holFim').value;
            const status = document.getElementById('holStatus').value;
            const descricao = document.getElementById('holDescricao').value;
            const preservar = document.getElementById('holPreservar').checked;
            const saveBtn = document.getElementById('saveNoExpedienteBtn');

            saveBtn.disabled = true;
            const origText = saveBtn.innerText;
            saveBtn.innerText = 'Aplicando...';

            apiFetchJson('api.php?action=save_no_expediente', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({
                    date_start: dateStart,
                    date_end: dateEnd,
                    status,
                    descricao,
                    preservar_afastamentos: preservar
                })
            })
            .then(data => {
                if (!data) return;
                if (data.success) {
                    showToast(data.message, 'success');
                    loadNoExpedienteList();
                    setTimeout(() => window.location.reload(), 1400);
                } else {
                    showToast(data.message || 'Erro ao aplicar dia sem expediente.', 'error');
                }
            })
            .catch(() => {
                showToast('Erro de rede ao salvar dia sem expediente.', 'error');
            })
            .finally(() => {
                saveBtn.disabled = false;
                saveBtn.innerText = origText;
            });
        });
    }
});

// Adicionar estilos CSS para animação spin do SVG de loading
const styleSheet = document.createElement("style");
styleSheet.innerText = `
@keyframes spin {
    from { transform: rotate(0deg); }
    to { transform: rotate(360deg); }
}
`;
document.head.appendChild(styleSheet);
