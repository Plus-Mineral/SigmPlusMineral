/**
 * SIGM - Sistema Integrado de Gestão Mineral
 * Módulo de Inteligência Artificial para Planejamento de O.S.
 */

const endereco = "https://api.groq.com/openai/v1/chat/completions";
const apiKey = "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"; 

// 1. Função para salvar o plano inteiro no banco (Arquivamento)
async function salvarPlanoNoBanco(osId, htmlCompleto) {
    const formData = new FormData();
    formData.append('os_id', osId);
    formData.append('html', htmlCompleto);
    formData.append('acao', 'salvar_plano');

    try {
        const resp = await fetch('salvar_plano.php', { method: 'POST', body: formData });
        console.log("Plano da OS #" + osId + " arquivado com sucesso.");
    } catch (e) {
        console.error("Erro ao salvar plano:", e);
    }
}

// 2. Registrar Check (Suporta marcar e desmarcar)
function registrarCheck(osId, nomeFase, estaMarcado) {
    const status = estaMarcado ? 1 : 0;
    
    // Normalização: remove acentos e espaços para criar um ID compatível com o banco
    const faseId = nomeFase.toLowerCase()
        .normalize('NFD')
        .replace(/[\u0300-\u036f]/g, "")
        .replace(/\s+/g, '_'); 

    const formData = new FormData();
    formData.append('os_id', osId);
    formData.append('fase_id', faseId);
    formData.append('nome_fase', nomeFase);
    formData.append('concluido', status);
    formData.append('acao', 'atualizar_checklist');

    fetch('salvar_plano.php', { method: 'POST', body: formData })
        .then(r => r.text())
        .then(res => console.log("Checklist sincronizado: " + nomeFase))
        .catch(e => console.error("Erro na sincronização:", e));
}

// 3. Aplicar Checks (Garante que o estado do banco reflita no Iframe)
function aplicarChecksSalvos(iframe, listaConcluidos) {
    const sincronizar = () => {
        const doc = iframe.contentDocument || iframe.contentWindow.document;
        const checkboxes = doc.querySelectorAll('input[type="checkbox"]');
        
        // Passo A: Reset - Desmarca tudo para evitar falso-positivo de cache
        checkboxes.forEach(cb => cb.checked = false);

        // Passo B: Marca apenas os IDs que vieram do banco como concluídos (status 1)
        listaConcluidos.forEach(faseId => {
            checkboxes.forEach(cb => {
                const onclickAttr = cb.getAttribute('onclick') || "";
                if (onclickAttr.includes(`'${faseId}'`)) {
                    cb.checked = true;
                }
            });
        });
    };

    // Executa ao carregar e tenta uma segunda vez após um breve delay (para renderização da IA)
    iframe.onload = sincronizar;
    setTimeout(sincronizar, 400); 
}

// 4. Fluxo Principal de Planejamento
async function prepararPlanejamento(objOS) {
    abrirModalIA();
    const iframe = document.getElementById("iframeIA");
    const loading = document.getElementById("loadingIA");
    
    iframe.style.display = "none";
    loading.style.display = "block";
    iframe.srcdoc = ""; 

    try {
        // PASSO A: Verificar se já existe um plano salvo para esta OS
        const checarBanco = await fetch(`verificar_plano.php?os_id=${objOS.id}`);
        const textoResposta = await checarBanco.text();
        
        let resultadoBanco;
        try {
            resultadoBanco = JSON.parse(textoResposta);
        } catch(e) {
            console.error("Resposta do servidor não é JSON:", textoResposta);
            throw new Error("Erro na comunicação com o banco de dados.");
        }

        if (resultadoBanco.status === 'sucesso') {
            console.log("Plano recuperado do banco.");
            iframe.srcdoc = resultadoBanco.html;
            aplicarChecksSalvos(iframe, resultadoBanco.concluidos);
            
            loading.style.display = "none";
            iframe.style.display = "block";
            return; 
        }

        // PASSO B: Se não existir, chama a inteligência artificial
        console.log("Plano não encontrado. Consultando Groq...");

        const dadosFormatados = `
    DETALHES DA ORDEM DE SERVIÇO:
    - OS ID: #${objOS.id}
    - EQUIPAMENTO: ${objOS.equipamento}
    - SERVIÇO: ${objOS.servico}
    - PRIORIDADE: ${objOS.prioridade}
    - EQUIPE: ${objOS.equipe_alocada}
    - MATERIAIS: ${objOS.materiais_insumos}
    - CUSTO ESTIMADO: R$ ${objOS.custo_total || objOS.custo_estimado || '0,00'}
    - DATA/HORA INÍCIO: ${objOS.data_inicio}
    - HORÁRIO ATUAL DE REFERÊNCIA: ${new Date().toLocaleTimeString()}
`;

        const promptSistema = `Você é o Engenheiro de Planejamento Sênior da Plus Mineral.
Gere um Plano de Ação técnico em HTML5/CSS3.

DIRETRIZES DE DESIGN:
1. LAYOUT: Fundo branco, fontes sem-serifa (Arial/Helvetica), padding de 20px.
2. CORES: Títulos em Verde Petróleo (#004d4d). Bordas suaves (#e0e0e0).
3. CRONOGRAMA: Use uma TABLE para listar etapas, HH e horários.
4. GANTT VISUAL: Represente o Gantt usando divs coloridas (Verde Petróleo) com larguras baseadas no HH.
5. CHECKLIST: Cada etapa deve ter um <input type="checkbox"> funcional.

Estrutura do HTML:
<!DOCTYPE html>
<html lang="pt-br">
<head>
    <meta charset="UTF-8">
    <style>
        :root { --primary: #004d4d; --accent: #c5a059; --bg: #f4f7f6; --white: #ffffff; }
        body { font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; background: var(--bg); margin: 0; padding: 20px; color: #333; }
        .container { max-width: 900px; margin: auto; background: var(--white); padding: 30px; border-radius: 8px; box-shadow: 0 2px 10px rgba(0,0,0,0.1); }
        
        /* Cabeçalho */
        .header { border-bottom: 2px solid var(--primary); padding-bottom: 15px; margin-bottom: 25px; display: flex; justify-content: space-between; align-items: center; }
        .header h1 { color: var(--primary); margin: 0; font-size: 22px; text-transform: uppercase; }
        .os-badge { background: var(--primary); color: white; padding: 5px 15px; border-radius: 20px; font-weight: bold; }

        /* Seções */
        h2 { color: var(--primary); font-size: 18px; border-left: 4px solid var(--accent); padding-left: 10px; margin-top: 30px; }
        
        /* Tabela de Cronograma */
        table { width: 100%; border-collapse: collapse; margin-top: 10px; }
        table th { background: #f8f9fa; color: var(--primary); text-align: left; padding: 12px; font-size: 13px; border-bottom: 2px solid #eee; }
        table td { padding: 12px; border-bottom: 1px solid #eee; font-size: 14px; }

        /* Gráfico de Gantt */
        .gantt-container { margin-top: 20px; background: #fafafa; border: 1px solid #eee; padding: 15px; border-radius: 5px; }
        .gantt-row { display: flex; align-items: center; margin-bottom: 10px; }
        .gantt-label { width: 150px; font-size: 12px; color: #666; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
        .gantt-bar-bg { flex-grow: 1; background: #eee; height: 20px; border-radius: 10px; position: relative; overflow: hidden; }
        .gantt-bar-fill { background: var(--primary); height: 100%; border-radius: 10px; transition: width 0.5s ease; }

        /* Checklist */
        .check-item { display: flex; align-items: center; gap: 10px; padding: 8px 0; }
        input[type="checkbox"] { width: 18px; height: 18px; cursor: pointer; accent-color: var(--primary); }

        .footer-note { margin-top: 30px; font-size: 11px; color: #999; text-align: center; border-top: 1px solid #eee; padding-top: 10px; }
        
        @media print { .no-print { display: none; } body { padding: 0; } .container { box-shadow: none; } }
    </style>
</head>
<body>
    <div class="container">
        <div class="header">
            <div>
                <h1>Plano de Ação Técnica</h1>
                <small>Engenharia de Planejamento - Plus Mineral</small>
            </div>
            <div class="os-badge">OS #[[ID_DA_OS]]</div>
        </div>

        <div class="details" style="display: grid; grid-template-columns: 1fr 1fr; gap: 20px; background: #f9f9f9; padding: 15px; border-radius: 5px;">
            <div><strong>Equipamento:</strong> [[TAG]]</div>
            <div><strong>Responsável:</strong> [[EQUIPE]]</div>
            <div><strong>Início Previsto:</strong> [[DATA]]</div>
            <div><strong>Custo Est.:</strong> [[CUSTO]]</div>
        </div>

        <h2>1. Cronograma de Execução</h2>
        <table>
            <thead>
                <tr>
                    <th width="50px">Check</th>
                    <th>Etapa Operacional</th>
                    <th>HH</th>
                    <th>Previsão</th>
                </tr>
            </thead>
            <tbody>
                <tr>
                    <td><input type="checkbox" onclick="window.parent.registrarCheck([[ID]], 'NOME DA ETAPA', this.checked)"></td>
                    <td>Mobilização de Ferramental e EPIs</td>
                    <td>0.5h</td>
                    <td>08:00 - 08:30</td>
                </tr>
            </tbody>
        </table>

        <h2>2. Gráfico de Gantt Operacional</h2>
        <div class="gantt-container">
            <div class="gantt-row">
                <div class="gantt-label">Etapa X</div>
                <div class="gantt-bar-bg">
                    <div class="gantt-bar-fill" style="width: 40%; margin-left: 0%;"></div>
                </div>
            </div>
        </div>

        <h2>3. Procedimentos de Segurança e Meio Ambiente</h2>
        <ul style="font-size: 14px; color: #444; line-height: 1.6;">
            </ul>

        <div class="footer-note">
            Documento gerado via SIGM IA em [[DATA_ATUAL]] - Plus Mineral S.A.
        </div>
    </div>
</body>
</html>

REQUISITO TÉCNICO OBRIGATÓRIO (CHECKBOX):
O atributo onclick deve ser exatamente: 
onclick="window.parent.registrarCheck(${objOS.id}, 'NOME DA ETAPA', this.checked)"

ESTRUTURA DO CONTEÚDO:
- Cabeçalho com Detalhes da OS.
- Seção "Plano de Manutenção e Segurança" (regras técnicas).
- Seção "Cronograma de Atividades" (com Tabela de Horários).
- Seção "Gráfico de Gantt" (Barras horizontais estilizadas).

RESPONDA APENAS O CÓDIGO HTML PURO, SEM MARKDOWN OU EXPLICAÇÕES.`;

        const resposta = await fetch(endereco, {
            method: "POST",
            headers: {
                "Content-Type": "application/json",
                "Authorization": `Bearer ${apiKey}`
            },
            body: JSON.stringify({
                model: "llama-3.3-70b-versatile",
                messages: [
                    { role: "system", content: promptSistema },
                    { role: "user", content: "ELABORE O PLANO DE AÇÃO PARA A OS #" + objOS.id + ":\n" + dadosFormatados }
                ],
                temperature: 0.2
            })
        });

        if (!resposta.ok) throw new Error("Erro na comunicação com a Groq");

        const json = await resposta.json();
        let htmlGerado = json.choices[0].message.content;
        
        // Limpeza de possíveis tags de markdown
        htmlGerado = htmlGerado.replace(/```html|```css|```/g, "").trim();

        // Exibe no iframe
        iframe.srcdoc = htmlGerado;
        
        // PASSO C: Salva o novo plano gerado para as próximas consultas
        salvarPlanoNoBanco(objOS.id, htmlGerado);
        
        loading.style.display = "none";
        iframe.style.display = "block";

    } catch (error) {
        console.error("Erro SIGM IA:", error);
        loading.style.display = "none";
        iframe.style.display = "block";
        iframe.srcdoc = `
            <div style="font-family:sans-serif; color:red; padding:20px; text-align:center; background:white; border:1px solid red; border-radius:8px;">
                <h3 style="color:#004d4d;">⚠️ Falha no Motor de Planejamento</h3>
                <p style="color:#333;">${error.message}</p>
                <button onclick="window.parent.fecharModalIA()" style="padding:10px 20px; cursor:pointer; background:#004d4d; color:white; border:none; border-radius:4px;">Fechar</button>
            </div>`;
    }
}

// Funções de controle do Modal
function abrirModalIA() { 
    const modal = document.getElementById("modalIA");
    if(modal) modal.style.display = "block"; 
}

function fecharModalIA() { 
    const modal = document.getElementById("modalIA");
    if(modal) modal.style.display = "none"; 
    document.getElementById("iframeIA").srcdoc = "";
}

window.onclick = function(event) {
    const modal = document.getElementById("modalIA");
    if (event.target == modal) fecharModalIA();
}