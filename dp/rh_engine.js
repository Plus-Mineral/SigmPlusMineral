// rh_engine.js - Motor de IA Especialista Plus Mineral (Versão de Alta Sensibilidade)
pdfjsLib.GlobalWorkerOptions.workerSrc = 'https://cdnjs.cloudflare.com/ajax/libs/pdf.js/3.11.174/pdf.worker.min.js';

async function buscarRequisitosVaga(cargoNome) {
    try {
        const resposta = await fetch(`get_conhecimento_cargo.php?cargo=${encodeURIComponent(cargoNome)}`);
        const dados = await resposta.json();
        return dados.sucesso ? dados.dados : null;
    } catch (e) {
        console.error("Erro ao buscar matriz de cargos:", e);
        return null;
    }
}

async function analisarCurriculoRH() {
    const fileInput = document.getElementById('curriculo');
    const vaga = document.getElementById('vaga').value;
    const nome = document.getElementById('nome_candidato').value;
    const btn = document.getElementById('btnAnalisar');
    const loading = document.getElementById('loading');
    const iframe = document.getElementById('resultadoIA');
    const placeholder = document.getElementById('placeholder');
    const acoes = document.getElementById('acoesPosAnalise');

    if (!fileInput.files[0] || !vaga || !nome) {
        return alert("Por favor, preencha o nome, selecione a vaga e anexe o currículo.");
    }

    btn.disabled = true;
    loading.style.display = 'flex';
    placeholder.style.display = 'none';
    iframe.style.display = 'none';

    try {
        const matrizCargos = await buscarRequisitosVaga(vaga);
        
        const file = fileInput.files[0];
        const arrayBuffer = await file.arrayBuffer();
        const pdf = await pdfjsLib.getDocument(arrayBuffer).promise;
        let textoExtraido = "";
        for (let i = 1; i <= pdf.numPages; i++) {
            const page = await pdf.getPage(i);
            const content = await page.getTextContent();
            textoExtraido += content.items.map(s => s.str).join(" ") + "\n";
        }

        let baseConhecimento = "";
        if (matrizCargos && matrizCargos.requisitos) {
            const r = matrizCargos.requisitos;
            const cursosTexto = r.cursos_complementares.map(c => `- ${c.nome} (${c.tipo})`).join("\n");

            baseConhecimento = `
            MATRIZ DE COMPETÊNCIAS OFICIAL:
            - Cargo: ${matrizCargos.nome_cargo}
            - Escolaridade Mínima: ${r.escolaridade.nivel} ${r.escolaridade.curso ? '[' + r.escolaridade.curso + ']' : ''} (${r.escolaridade.tipo})
            - CNH Mínima: Categoria ${r.cnh.categoria} (${r.cnh.tipo})
            - NRs: ${r.nrs.lista} (${r.nrs.tipo})
            - Cursos Adicionais Requeridos: 
            ${cursosTexto || "Nenhum curso específico."}
            `;
        }

        const promptSistema = `Você é o Auditor Técnico de RH da Plus Mineral. Sua análise deve ser extremamente objetiva e baseada na matriz de competências fornecida.

        REGRAS GERAIS DE AVALIAÇÃO:
        1. ESCOLARIDADE: Fundamental < Médio < Técnico < Superior.
           - Se o currículo não tiver o nível exigido como "Obrigatório": [SCORE] 0 (REPROVADO POR REQUISITO CRÍTICO).
           - Se o currículo tiver nível igual ou superior: atende.
           - Superiores correlatos podem ser aceitos com até 90% da pontuação.

        2. CNH: B < C < D < E.
           - Se o cargo exigir CNH e o currículo não informar: [SCORE] 0.
           - Categoria abaixo do exigido: [SCORE] 0.
           - Categoria acima do exigido: +10 pontos e adicione selo "SOBREQUALIFICADO".
           - Se o requisito estiver marcado como N/A, não penalize.

        3. NRs OBRIGATÓRIAS:
           - Se a NR for obrigatória e não aparecer no currículo, o resultado é [SCORE] 0.
           - NRs listadas como desejáveis somam pontos apenas se presentes.

        4. CURSOS E DIFERENCIAIS:
           - Cursos obrigatórios não atendidos podem zerar o score.
           - Cursos desejáveis encontrados: +5 pontos cada.
           - Termos próximos e cursos similares devem ser considerados para desejáveis.

        5. BÔNUS DE MINERAÇÃO:
           - Experiência explícita em mineração: +10 pontos.

        6. PRIORIDADE DE VEREDITO:
           - Score 0 = REPROVADO POR REQUISITO CRÍTICO.
           - 1-49 = REPROVADO (Abaixo da média técnica).
           - 50-70 = QUALIFICADO.
           - 71-100 = ALTAMENTE QUALIFICADO.

        7. Foco estrito no currículo: use apenas o texto extraído do PDF do candidato. Ignore qualquer ruído, cabeçalhos ou elementos não textuais.

        MATRIZ DE COMPETÊNCIAS OFICIAL:
        - Cargo: ${matrizCargos.nome_cargo}
        - Escolaridade: ${r.escolaridade.nivel}${r.escolaridade.curso ? ' [' + r.escolaridade.curso + ']' : ''} (${r.escolaridade.tipo})
        - CNH: ${r.cnh.categoria || 'N/A'} (${r.cnh.tipo})
        - NRs: ${r.nrs.lista || 'N/A'} (${r.nrs.tipo})
        - Cursos Complementares: ${cursosTexto || 'Nenhum curso específico.'}

        INSTRUÇÕES DE SAÍDA:
        - Inicie OBRIGATORIAMENTE com [SCORE] valor [/SCORE] de 0 a 100.
        - Produza HTML Bootstrap 5 válido.
        - Crie um card principal "Análise de Requisitos" com uma tabela: Requisito | Status | Peso Aplicado | Observação.
        - Inclua um bloco de veredito com o score e o motivo principal.
        - Se score for 0, destaque com um alert vermelho e explique o requisito crítico faltante.
        - Não retorne código JavaScript nem scripts, apenas HTML e conteúdo do relatório.`;

        const respostaIA = await fetch('openai_proxy.php', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json'
            },
            body: JSON.stringify({
                model: 'llama-3.3-70b-versatile',
                messages: [
                    { role: 'system', content: promptSistema },
                    { role: 'user', content: `Candidato: ${nome}\nTexto do Currículo:\n${textoExtraido}` }
                ],
                temperature: 0.0
            })
        });

        const jsonIA = await respostaIA.json();
        let htmlGerado = jsonIA.choices[0].message.content.replace(/```html|```/g, "").trim();

        let scoreFinal = 0;
        const scoreMatch = htmlGerado.match(/\[SCORE\]\s*(\d+)\s*\[\/SCORE\]/);
        if (scoreMatch) {
            scoreFinal = scoreMatch[1];
            htmlGerado = htmlGerado.replace(/\[SCORE\].*?\[\/SCORE\]/, "");
        }

        // Renderização com suporte a tabelas e alertas
        iframe.srcdoc = `
            <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
            <style>
                body { padding: 20px; background: #f8f9fa; font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; }
                .card { border: none; border-radius: 15px; box-shadow: 0 4px 15px rgba(0,0,0,0.1); margin-bottom: 20px; }
                .table { font-size: 0.9rem; }
                .badge-check { background-color: #198754; }
                .badge-fail { background-color: #dc3545; }
            </style>
            <div class="container">${htmlGerado}</div>`;
        
        iframe.style.display = "block";
        if(acoes) acoes.style.display = 'block';

        // Persistência com Score Real
        const formData = new FormData();
        formData.append('nome_candidato', nome);
        formData.append('vaga', vaga);
        formData.append('relatorio_html', htmlGerado);
        formData.append('curriculo', file);
        formData.append('match_score', scoreFinal);

        await fetch('processar_analise_rh.php', { method: 'POST', body: formData });

    } catch (error) {
        console.error("Erro na análise:", error);
        alert("Erro técnico ao processar currículo.");
    } finally {
        loading.style.display = "none";
        btn.disabled = false;
    }
}