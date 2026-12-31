# Repetir tarefas no Quadro · 31/12/2026 (aprovado pelo dono)

**Por quê:** o Luiz pediu a tarefa "Pontos de contato" sozinha em "A fazer" toda segunda e sexta. O dono quer que cada gestor programe as próprias tarefas, sem depender do admin.

**O que é:** uma tarefa pode repetir em dias da semana (segunda a sexta) e hora marcados. O gestor cria, edita, pausa e exclui só as dele; o admin, as de todos. Cartão com 🔁 e botão "Minhas repetições".

**Regras**
- Se a anterior (ou outra tarefa aberta igual: mesmo título, cliente e responsável) ainda está aberta, não cria outra; a rodada do dia conta como feita.
- Criar, editar ou religar depois da hora de hoje: começa na próxima data, nunca no passado.
- Servidor fora do ar na hora: cria assim que voltar, no mesmo dia. Dia perdido não é recuperado.
- Dono desativado, cliente inativo/desligado ou que passou para outro gestor: não cria.
- Não dá XP. Com cliente, vale a regra que já existe para toda tarefa de cliente: ele só fica concluído no dia quando todas terminam.
- Excluir a repetição não apaga as tarefas já criadas.

**Caminhos vistos:** (A) "Repetir" na tarefa, **escolhido**; (B) abrir a aba Automações aos gestores: técnica demais e dá para desligar o "Revisar cliente"; (C) só o admin configura: vira gargalo.

**Como:** tabela própria `repeticoes` (v50) e `tarefas.repeticao_id`; `src/Repeticoes.php`, chamada pelo mesmo `Automacoes::tick` de cada minuto. Sem `origem_chave` na tarefa (a Semana apaga as abertas que têm). Fora: fim de semana, repetição mensal, várias pessoas numa mesma repetição.
