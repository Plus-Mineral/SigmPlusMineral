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

        const apiKey = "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";
        
        const promptSistema = `Você é o Auditor Técnico de RH da Plus Mineral. Sua análise deve ser matematicamente precisa e implacável com requisitos obrigatórios.

        TABELA DE HIERARQUIA E PESOS (RIGOR TOTAL):
        1. ESCOLARIDADE: Fundamental (1) < Médio (2) < Técnico (3) < Superior (5).
           - Candidato ABAIXO do nível solicitado em item "Obrigatório": [SCORE] 0 (DESCLASSIFICADO).
           - Candidato IGUAL ao solicitado: Atende.
           - Candidato ACIMA do solicitado (ex: Médio p/ vaga de Fundamental): BÔNUS de +10 pontos.
           - CORRELAÇÃO SUPERIOR: Para Superior, aceite áreas correlatas (ex: Administração aceita Gestão Comercial/Financeira) com 90% da pontuação original.

        2. CNH: B < C < D < E.
           - Falta de CNH quando exigida: [SCORE] 0 (DESCLASSIFICADO).
           - Categoria ABAIXO da exigida em item "Obrigatório": [SCORE] 0 (DESCLASSIFICADO) E não pode aumentar por nenhum outro item.
           - Categoria ACIMA da exigida (ex: Tem E para vaga de B): BÔNUS de +10 pontos e selo "SOBREQUALIFICADO".

        3. FILTROS CRÍTICOS (HARD FILTERS):
           - Qualquer item marcado como "Obrigatório" (Escolaridade, CNH, NR ou Curso) não localizado no texto: [SCORE] 0 e não aumentará por nenhum outro item.
           - Se o score for 0, o veredito deve ser "REPROVADO POR REQUISITO CRÍTICO".

        4. BÔNUS E DIFERENCIAIS:
           - Item "Desejável" presente: +5 pontos cada.
           - Experiência em Mineração: +10 pontos.

        ${baseConhecimento}

        INSTRUÇÕES DE SAÍDA:
        - Inicie OBRIGATORIAMENTE com [SCORE] valor [/SCORE] de 0 a 100.
        - Use HTML Bootstrap 5.
        - Crie um Card de "Análise de Requisitos" com uma tabela contendo: Requisito | Status (OK, Superou, Insuficiente) | Peso Aplicado.
        - Se o Score for 0, destaque o motivo em um Alert vermelho.`;

        const respostaIA = await fetch("https://api.groq.com/openai/v1/chat/completions", {
            method: "POST",
            headers: {
                "Content-Type": "application/json",
                "Authorization": `Bearer ${apiKey}`
            },
            body: JSON.stringify({
                model: "llama-3.3-70b-versatile",
                messages: [
                    { role: "system", content: promptSistema },
                    { role: "user", content: `Candidato: ${nome}\nTexto do Currículo:\n${textoExtraido}` }
                ],
                temperature: 0.0 // Rigidez máxima, sem variação criativa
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