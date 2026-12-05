# Roadmap — Torque

Cada item é entregue com testes, CI verde e critérios de aceite definidos antes do código.
O porquê da reescrita está em [docs/DIAGNOSTICO.md](docs/DIAGNOSTICO.md).

- [x] 1. Modernização: Laravel 13, PostgreSQL, Pest/Pint/Larastan, CI; cadastro da oficina com o proprietário e isolamento *fail-closed* por oficina
- [x] 2. Equipe: convites, papéis (proprietário, consultor técnico, mecânico) e Policies
- [x] 3. Clientes (CPF/CNPJ) e veículos (placa antiga e Mercosul, quilometragem, histórico por placa)
- [x] 4. Catálogo: serviços de mão de obra (preço e tempo padrão) e peças (SKU, custo e preço em centavos, estoque mínimo)
- [x] 5. Estoque: razão de movimentações *append-only*, custo médio, alerta abaixo do mínimo
- [x] 6. Orçamentos: itens de peça e serviço, descontos, validade, totais em centavos e PDF
- [x] 7. Aprovação do cliente por link assinado, item a item, com registro de quando e de onde
- [x] 8. Ordem de serviço: aberta a partir do orçamento aprovado, etapas do pátio, mecânico responsável e baixa de peças idempotente
- [x] 9. Agenda da oficina: boxes e elevadores sem reserva sobreposta (garantida no banco)
- [x] 10. Recebimentos: formas de pagamento, parcelas, recibo e caixa do dia
- [x] 11. Revisões e garantia: lembretes por data e quilometragem, gerados por agendamento idempotente
- [x] 12. Painel e relatórios: faturamento, ticket médio, serviços mais vendidos, produtividade por mecânico e margem de peças
- [x] 13. Auditoria *append-only* de quem alterou o quê
- [x] 14. API REST v1 (Sanctum) documentada em OpenAPI
- [x] 15. Docker Compose, scripts de 1 comando (Windows e WSL), login de desenvolvimento e README final
