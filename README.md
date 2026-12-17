# Cadastro de clientes (Rolfing com Bruno)

Formulário público que grava no Notion (tabela Clientes).

- `index.html`: página do formulário
- `enviar.php`: recebe o envio e fala com o Notion
- `.cpanel.yml`: copia `index.html`, `enviar.php` e `.htaccess` para `public_html/cadastro`
- `LEIA-ME.md`: instalação
- `formulario-config.exemplo.php`: modelo da configuração

A chave do Notion fica só no servidor, em `public_html/formulario-config.php`. Nunca coloque esse arquivo neste repositório.
