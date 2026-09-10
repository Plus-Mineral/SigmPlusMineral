import { initializeApp } from "https://esm.sh/firebase@10/app";
import { getAI, getGenerativeModel, GoogleAIBackend } from "https://esm.sh/firebase@10/ai";

// TODO(developer): Substitua pelas configurações do seu Firebase
const firebaseConfig = {
  // apiKey: "...",
  // authDomain: "...",
  // projectId: "...",
  // storageBucket: "...",
  // messagingSenderId: "...",
  // appId: "..."
};

// Inicializa o Firebase
const firebaseApp = initializeApp(firebaseConfig);
const ai = getAI(firebaseApp, { backend: new GoogleAIBackend() });

// Configura o modelo Gemini 3.7 Flash com instrução de sistema rigorosa para JSON
const model = getGenerativeModel(ai, { 
    model: "gemini-3.7-flash",
    systemInstruction: "Responda exclusivamente com um objeto JSON válido. Não inclua raciocínio, tags <think>, markdown, explicações ou texto antes/depois do JSON."
});

// aprd_engine.js - Motor de IA Auditor de APRD (Análise Preliminar de Risco Diário)
// Baseado no padrão rh_engine.js — Plus Mineral
pdfjsLib.GlobalWorkerOptions.workerSrc = 'https://cdnjs.cloudflare.com/ajax/libs/pdf.js/3.11.174/pdf.worker.min.js';

// ─── Utilitários ─────────────────────────────────────────────────────────────

const $id = id => document.getElementById(id);

function escapeHtml(value) {
    return String(value ?? '').replace(/[&<>'"]/g, char => ({
        '&': '&amp;', '<': '&lt;', '>': '&gt;', "'": '&#39;', '"': '&quot;'
    }[char]));
}

function lerDataUrl(file) {
    return new Promise((resolve, reject) => {
        const reader = new FileReader();
        reader.onload  = () => resolve(reader.result);
        reader.onerror = reject;
        reader.readAsDataURL(file);
    });
}

// Converte arquivo para o formato GenerativePart do Gemini (inlineData)
async function arquivoParaImagens(file) {
    if (file.type !== 'application/pdf') {
        const base64EncodedDataPromise = new Promise((resolve) => {
            const reader = new FileReader();
            reader.onloadend = () => resolve(reader.result.split(',')[1]);
            reader.readAsDataURL(file);
        });
        return [{ inlineData: { data: await base64EncodedDataPromise, mimeType: file.type } }];
    }
    const pdf    = await pdfjsLib.getDocument(await file.arrayBuffer()).promise;
    const paginas = [];
    for (let n = 1; n <= Math.min(pdf.numPages, 8); n++) {
        const page   = await pdf.getPage(n);
        const view   = page.getViewport({ scale: 1.5 });
        const canvas = document.createElement('canvas');
        canvas.width  = view.width;
        canvas.height = view.height;
        await page.render({ canvasContext: canvas.getContext('2d'), viewport: view }).promise;
        const dataUrl = canvas.toDataURL('image/jpeg', 0.82);
        const base64Data = dataUrl.split(',')[1];
        paginas.push({ inlineData: { data: base64Data, mimeType: 'image/jpeg' } });
    }
    return paginas;
}

// Normaliza e valida o JSON retornado pela IA
function normalizar(d) {
    return {
        data:                       d.data                       || 'Não identificada',
        inicio:                     d.inicio                     || 'Não identificado',
        termino:                    d.termino                    || 'Não identificado',
        empresa:                    d.empresa                    || 'Não identificada',
        num_funcionarios:           Number(d.num_funcionarios)   || 0,
        servico:                    d.servico                    || 'Não identificado',
        equipamento:                d.equipamento                || 'Não identificado',
        equipamento_compativel:     d.equipamento_compativel     !== false,
        epis:                       Array.isArray(d.epis)                  ? d.epis                  : [],
        secoes:                     Array.isArray(d.secoes)                ? d.secoes                : [],
        riscos:                     Array.isArray(d.riscos)                ? d.riscos                : [],
        assinaturas_participantes:  Number(d.assinaturas_participantes)    || 0,
        responsavel_assinou:        d.responsavel_assinou                  === true,
        responsavel_nome:           d.responsavel_nome                     || 'Não identificado',
        score:                      Math.max(0, Math.min(100, Number(d.score) || 0)),
        itens:                      Array.isArray(d.itens)                 ? d.itens                 : [],
        observacoes:                d.observacoes                          || 'Nenhuma observação adicional.',
    };
}

// Alguns modelos retornam o raciocínio em <think> antes do JSON solicitado.
function extrairJsonResposta(texto) {
    let limpo = String(texto || '')
        .replace(/<think>[\s\S]*?<\/think>/gi, '')
        .replace(/^\s*```(?:json)?\s*/i, '')
        .replace(/\s*```\s*$/i, '')
        .trim();

    const inicio = limpo.indexOf('{');
    if (inicio < 0) {
        throw new Error('A IA não retornou um objeto JSON.');
    }

    let profundidade = 0;
    let emString = false;
    let escapado = false;
    for (let indice = inicio; indice < limpo.length; indice++) {
        const caractere = limpo[indice];
        if (emString) {
            if (escapado) escapado = false;
            else if (caractere === '\\') escapado = true;
            else if (caractere === '"') emString = false;
            continue;
        }
        if (caractere === '"') emString = true;
        else if (caractere === '{') profundidade++;
        else if (caractere === '}' && --profundidade === 0) {
            try {
                return JSON.parse(limpo.slice(inicio, indice + 1));
            } catch (erro) {
                throw new Error('A IA retornou JSON inválido: ' + erro.message);
            }
        }
    }
    throw new Error('A resposta da IA foi interrompida antes do fim do JSON.');
}

function exibirDiagnosticoIA(mensagem, detalhes = '') {
    const painel = document.getElementById('diagnosticoIA');
    if (!painel) return;
    painel.innerHTML = `<strong>Diagnóstico da geração:</strong><br>${escapeHtml(mensagem)}${detalhes ? `<details class="mt-2"><summary>failed_generation / error log</summary><pre class="mb-0 mt-2">${escapeHtml(detalhes)}</pre></details>` : ''}`;
    painel.style.display = 'block';
}

// ─── Renderização do Relatório ────────────────────────────────────────────────

function badgeConforme(conforme) {
    return conforme
        ? '<span class="badge text-bg-success">Conforme</span>'
        : '<span class="badge text-bg-danger">Não conforme</span>';
}

function badgeSim(valor) {
    return valor
        ? '<span class="badge text-bg-success">Sim</span>'
        : '<span class="badge text-bg-danger">Não / N.I.</span>';
}

function renderizar(a) {
    const naoConformes = a.itens.filter(i => i.conforme !== true);
    const scoreColor   = a.score >= 80 ? '#198754' : a.score >= 50 ? '#f0ad4e' : '#dc3545';

    // ── Critério 1: Equipamento vs Serviço ──────────────────────────────────
    const itensCrit1 = a.itens.filter(i => i.criterio === 1);
    const rowsCrit1  = itensCrit1.map(i =>
        `<tr>
            <td>${escapeHtml(i.verificacao)}</td>
            <td>${badgeConforme(i.conforme)}</td>
            <td>${escapeHtml(i.evidencia || '—')}</td>
        </tr>`
    ).join('') || `<tr><td colspan="3" class="text-muted text-center">Sem itens avaliados.</td></tr>`;

    // ── Critério 2: EPIs ─────────────────────────────────────────────────────
    const rowsEpi = a.epis.map(e =>
        `<tr>
            <td>${escapeHtml(e.nome)}</td>
            <td>${e.obrigatorio
                ? '<span class="badge text-bg-warning text-dark">Obrigatório</span>'
                : '<span class="badge text-bg-secondary">Desejável</span>'}</td>
            <td>${badgeSim(e.marcado)}</td>
            <td>${badgeConforme(!e.obrigatorio || e.marcado)}</td>
        </tr>`
    ).join('') || `<tr><td colspan="4" class="text-muted text-center">Nenhum EPI identificado na imagem.</td></tr>`;

    // ── Critério 3: Participantes ────────────────────────────────────────────
    const numOk      = a.num_funcionarios === a.assinaturas_participantes;
    const respOk     = a.responsavel_assinou;
    const partStatus = numOk && respOk;

    // ── Critério 4: Seções ───────────────────────────────────────────────────
    const rowsSecao = a.secoes.map(s => {
        const conforme = !s.aplicavel || s.assinalada || s.marcado_na;
        return `<tr>
            <td>${escapeHtml(s.nome)}</td>
            <td>${badgeSim(s.aplicavel)}</td>
            <td>${badgeSim(s.assinalada)}</td>
            <td>${badgeSim(s.marcado_na)}</td>
            <td>${badgeConforme(conforme)}</td>
        </tr>`;
    }).join('') || `<tr><td colspan="5" class="text-muted text-center">Nenhuma seção identificada na imagem.</td></tr>`;

    // ── Critério 5: Riscos e Prevenções ──────────────────────────────────────
    const rowsRisco = a.riscos.map(r => {
        const conforme = r.sim_nao !== 'SIM' || r.prevencao_assinalada;
        return `<tr>
            <td>${escapeHtml(r.risco)}</td>
            <td>${r.sim_nao === 'SIM'
                ? '<span class="badge text-bg-danger">SIM</span>'
                : '<span class="badge text-bg-secondary">NÃO</span>'}</td>
            <td>${badgeSim(r.prevencao_assinalada)}</td>
            <td>${badgeConforme(conforme)}</td>
        </tr>`;
    }).join('') || `<tr><td colspan="4" class="text-muted text-center">Nenhum risco identificado na imagem.</td></tr>`;

    // ── Resumo de não conformidades ──────────────────────────────────────────
    const resumoNC = naoConformes.length
        ? `<div class="alert alert-danger">
               <strong><i class="bi bi-exclamation-triangle-fill me-2"></i>${naoConformes.length} não conformidade(s) encontrada(s):</strong>
               <ul class="mb-0 mt-2">
                   ${naoConformes.map(i =>
                       `<li><strong>[Critério ${i.criterio}] ${escapeHtml(i.categoria)}:</strong> ${escapeHtml(i.verificacao)} — <em>${escapeHtml(i.evidencia || 'Sem evidência')}</em></li>`
                   ).join('')}
               </ul>
           </div>`
        : `<div class="alert alert-success"><strong><i class="bi bi-check-circle-fill me-2"></i>APRD sem não conformidades identificadas.</strong></div>`;

    return `
        <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css">
        <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.1/font/bootstrap-icons.css">
        <style>
            body      { padding: 24px; background: #f4f6f8; font-family: 'Segoe UI', Arial, sans-serif; }
            .card     { border: 0; border-radius: 12px; box-shadow: 0 3px 14px rgba(23,50,77,.12); margin-bottom: 18px; }
            .card-header { border-radius: 12px 12px 0 0 !important; font-weight: 600; }
            .score-badge { font-size: 2rem; font-weight: 700; color: ${scoreColor}; }
            .table    { font-size: .875rem; }
            h2.sec    { font-size: 1rem; font-weight: 600; text-transform: uppercase; letter-spacing: .04em; color: #087f8c; margin-bottom: 0; }
        </style>

        <div class="container-fluid">

            <!-- Cabeçalho da APRD -->
            <div class="card">
                <div class="card-header bg-dark text-white d-flex justify-content-between align-items-center">
                    <div>
                        <i class="bi bi-file-earmark-medical me-2"></i>
                        <strong>APRD — ${escapeHtml(a.data)} &nbsp;|&nbsp; ${escapeHtml(a.inicio)} – ${escapeHtml(a.termino)}</strong>
                    </div>
                    <div class="score-badge">${a.score}/100</div>
                </div>
                <div class="card-body">
                    <div class="row g-2">
                        <div class="col-md-6"><strong>Empresa:</strong> ${escapeHtml(a.empresa)}</div>
                        <div class="col-md-6"><strong>Serviço:</strong> ${escapeHtml(a.servico)}</div>
                        <div class="col-md-6"><strong>Equipamento declarado:</strong> ${escapeHtml(a.equipamento)}</div>
                        <div class="col-md-6"><strong>Não conformidades:</strong>
                            <span class="badge ${naoConformes.length ? 'text-bg-danger' : 'text-bg-success'} fs-6">${naoConformes.length}</span>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Critério 1: Equipamento vs Serviço -->
            <div class="card">
                <div class="card-header bg-light">
                    <h2 class="sec"><i class="bi bi-truck me-2"></i>Critério 1 — Equipamento × Serviço</h2>
                </div>
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-sm table-hover align-middle mb-0">
                            <thead class="table-light"><tr><th>Verificação</th><th>Status</th><th>Evidência</th></tr></thead>
                            <tbody>${rowsCrit1}</tbody>
                        </table>
                    </div>
                </div>
            </div>

            <!-- Critério 2: EPIs -->
            <div class="card">
                <div class="card-header bg-light">
                    <h2 class="sec"><i class="bi bi-shield-shaded me-2"></i>Critério 2 — EPIs Obrigatórios</h2>
                </div>
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-sm table-hover align-middle mb-0">
                            <thead class="table-light"><tr><th>EPI</th><th>Exigência</th><th>Marcado</th><th>Conformidade</th></tr></thead>
                            <tbody>${rowsEpi}</tbody>
                        </table>
                    </div>
                </div>
            </div>

            <!-- Critério 3: Participantes e Liberação -->
            <div class="card">
                <div class="card-header bg-light">
                    <h2 class="sec"><i class="bi bi-people me-2"></i>Critério 3 — Participantes e Liberação</h2>
                </div>
                <div class="card-body">
                    <div class="row g-3">
                        <div class="col-md-4 text-center">
                            <div class="fs-4 fw-bold">${a.num_funcionarios}</div>
                            <div class="text-muted small">Funcionários declarados</div>
                        </div>
                        <div class="col-md-4 text-center">
                            <div class="fs-4 fw-bold">${a.assinaturas_participantes}</div>
                            <div class="text-muted small">Assinaturas na APRD</div>
                        </div>
                        <div class="col-md-4 text-center">
                            <div class="fs-5">${badgeSim(a.responsavel_assinou)}</div>
                            <div class="text-muted small">Responsável (${escapeHtml(a.responsavel_nome)}) assinou</div>
                        </div>
                    </div>
                    <hr>
                    <p class="mb-0">
                        <strong>Conformidade geral:</strong> ${badgeConforme(partStatus)}
                        ${!numOk ? `<span class="text-danger ms-2 small">⚠ Nº declarado (${a.num_funcionarios}) ≠ assinaturas (${a.assinaturas_participantes})</span>` : ''}
                        ${!respOk ? `<span class="text-danger ms-2 small">⚠ Responsável não assinou a liberação</span>` : ''}
                    </p>
                </div>
            </div>

            <!-- Critério 4: Seções -->
            <div class="card">
                <div class="card-header bg-light">
                    <h2 class="sec"><i class="bi bi-ui-checks me-2"></i>Critério 4 — Assinação das Seções</h2>
                </div>
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-sm table-hover align-middle mb-0">
                            <thead class="table-light">
                                <tr><th>Seção</th><th>Aplicável</th><th>Assinalada</th><th>Marcado N/A</th><th>Conformidade</th></tr>
                            </thead>
                            <tbody>${rowsSecao}</tbody>
                        </table>
                    </div>
                </div>
            </div>

            <!-- Critério 5: Riscos e Prevenções -->
            <div class="card">
                <div class="card-header bg-light">
                    <h2 class="sec"><i class="bi bi-exclamation-diamond me-2"></i>Critério 5 — Riscos e Prevenções</h2>
                </div>
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-sm table-hover align-middle mb-0">
                            <thead class="table-light">
                                <tr><th>Risco</th><th>Há risco?</th><th>Prevenção assinalada</th><th>Conformidade</th></tr>
                            </thead>
                            <tbody>${rowsRisco}</tbody>
                        </table>
                    </div>
                </div>
            </div>

            <!-- Observações -->
            <div class="card">
                <div class="card-header bg-light">
                    <h2 class="sec"><i class="bi bi-chat-left-text me-2"></i>Observações</h2>
                </div>
                <div class="card-body">
                    <p class="mb-0">${escapeHtml(a.observacoes)}</p>
                </div>
            </div>

            <!-- Resumo -->
            ${resumoNC}

        </div>`;
}

// ─── Análise Principal ────────────────────────────────────────────────────────

async function analisarAPRD(event) {
    event.preventDefault();

    const files       = [...$id('arquivos_aprd').files];
    const contexto    = $id('observacoes')?.value || '';
    const btn         = $id('btnAnalisar');
    const loading     = $id('loading');
    const iframe      = $id('resultadoIA');
    const placeholder = $id('placeholder');

    if (!files.length) {
        return alert('Selecione ao menos um documento de APRD (imagem ou PDF).');
    }

    btn.disabled              = true;
    loading.style.display     = 'flex';
    placeholder.style.display = 'none';
    iframe.style.display      = 'none';

    try {
        // Converte todos os arquivos em entradas de imagem para a IA
        const imagens = [];
        for (const file of files) {
            const imgs = await arquivoParaImagens(file);
            imagens.push(...imgs);
        }

        const promptSistema = `Você é auditor especialista em Segurança do Trabalho da Plus Mineral.
Analise TODAS as imagens da APRD (Análise Preliminar de Risco Diário) — frente e verso — incluindo campos manuscritos, marcações a caneta, assinaturas visíveis e checkboxes assinalados.

ESTRUTURA DO FORMULÁRIO:
FRENTE:
- Cabeçalho: empresa, data (dd/mm/aaaa), nº de funcionários na atividade, início (HH:MM), término (HH:MM), descrição do serviço
- Equipamento: uma das opções marcada (Munck, Guindaste, Ponte Rolante, Plataforma Elevatória, Outros, Não Aplicável)
- EPIs: lista de itens com marcação SIM/NÃO
- Seções de Precauções: cada seção possui itens a assinalar e um campo ( )NA
  Seções: Trabalho em Mecânica, Trabalho em Altura, Trabalho Quente, Içamento de Cargas, Condução de Veículos, Produção, Ações Gerais, Proteção das Mãos

VERSO:
- Riscos e Prevenções: pares Risco × Prevenção, cada par com ( )SIM ( )NÃO
  Riscos: Queda de Pessoas/Trabalho em Altura, Queda de Material/Equipamento, Vazamento/Derramamento, Intoxicação, Projeção de Fagulhas, Esmagamento, Esforço Excessivo, Colisão, Batida Contra, Lesão/Corte, Queimadura por Chama/Produto Químico, Choque Elétrico, Funcionar Equipamento, Torção, Atropelamento/Tombamento, Agarramento/Pensamento, Explosão/Incêndio, Ruído, Outro
- Participantes: tabela com linhas Nome | Função | Assinatura — conte APENAS as linhas com assinatura visível
- Liberação: Nome do Responsável | Setor/Função | Assinatura — verifique se há assinatura

CRITÉRIOS DE AUDITORIA — gere "itens" para CADA critério:
1 (Equipamento × Serviço): o equipamento marcado é compatível com a descrição do serviço? Se "Não Aplicável" está marcado, verifique se realmente não há equipamento necessário.
2 (EPIs): para a atividade descrita, quais EPIs são obrigatórios? Estão todos marcados como SIM? Liste CADA EPI individualmente em "epis".
3 (Participantes): o número declarado de funcionários corresponde ao número de assinaturas de participantes? O responsável assinou a liberação?
4 (Seções): cada seção que se aplica à atividade tem ao menos um item assinalado? Se nenhum item for aplicável, o campo ( )NA deve estar assinalado — caso contrário é não conformidade.
5 (Riscos e Prevenções): cada risco marcado como SIM possui a prevenção correspondente devidamente assinalada?

REGRAS IMPORTANTES:
- Se não conseguir ler uma marcação com clareza, marque como não conforme e explique na "evidencia".
- Nunca invente dados — baseie-se estritamente no que está visível.
- Score 0–100: 100 = todos os critérios conformes, desconte proporcionalmente por não conformidades.

RETORNE SOMENTE JSON VÁLIDO, sem markdown, neste formato exato:
{
  "data": "dd/mm/aaaa",
  "inicio": "HH:MM",
  "termino": "HH:MM",
  "empresa": "",
  "num_funcionarios": 0,
  "servico": "",
  "equipamento": "",
  "equipamento_compativel": true,
  "epis": [
    { "nome": "", "obrigatorio": true, "marcado": true }
  ],
  "secoes": [
    { "nome": "", "aplicavel": true, "assinalada": true, "marcado_na": false }
  ],
  "riscos": [
    { "risco": "", "sim_nao": "SIM", "prevencao_assinalada": true }
  ],
  "assinaturas_participantes": 0,
  "responsavel_assinou": false,
  "responsavel_nome": "",
  "score": 0,
  "itens": [
    { "criterio": 1, "categoria": "Equipamento x Serviço", "verificacao": "", "conforme": true, "evidencia": "" }
  ],
  "observacoes": ""
}`;

        const promptTexto = promptSistema + (contexto ? `\n\nContexto adicional fornecido pelo auditor: ${contexto}` : '');

        // Chama o modelo Gemini da Google passando o texto e as partes de imagem
        const result = await model.generateContent([promptTexto, ...imagens]);
        const response = result.response;
        const textoIA = response.text();

        const analise  = normalizar(extrairJsonResposta(textoIA));
        const htmlGerado = renderizar(analise);

        iframe.srcdoc        = htmlGerado;
        iframe.style.display = 'block';

        // Persistência no banco
        const form = new FormData();
        form.append('analise_json',  JSON.stringify(analise));
        form.append('relatorio_html', htmlGerado);
        form.append('arquivo',        files[0]);

        const salvo = await fetch('processar_aprd.php', { method: 'POST', body: form });
        if (!salvo.ok) {
            console.warn('Análise exibida, mas não foi possível salvar no banco.');
        }

    } catch (error) {
        console.error('Erro na análise APRD:', error);
        alert('Erro ao analisar APRD: ' + error.message);
        placeholder.style.display = 'block';
    } finally {
        loading.style.display = 'none';
        btn.disabled          = false;
    }
}

document.getElementById('formAPRD').addEventListener('submit', analisarAPRD);