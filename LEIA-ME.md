# Formulário de cadastro de cliente (grava no Notion)

## O que tem aqui
- public/index.html: a página do formulário (4 etapas).
- public/enviar.php: recebe o envio e cria a ficha na tabela Clientes, com status "Entrar em contato".
- formulario-config.exemplo.php: modelo do arquivo com a chave do Notion.

## Instalação
1. Crie a integração no Notion. Em notion.so/profile/integrations, crie uma integração interna.
   Marque só as permissões "Ler conteúdo" e "Inserir conteúdo". Copie a chave (começa com ntn_ ou secret_).
2. Na tabela Clientes, abra o menu de três pontos, vá em Conexões e adicione essa integração.
3. Na Kangaroo Host, crie um subdomínio (sugestão: cadastro.brunobernardes.com.br) e ative o HTTPS.
4. Suba o conteúdo da pasta public/ para a pasta pública desse subdomínio.
5. Copie formulario-config.exemplo.php para UMA pasta acima da pasta pública, com o nome formulario-config.php.
   Esse arquivo não pode ficar dentro da pasta pública nem em nenhum repositório.
6. Edite formulario-config.php: cole a chave e confira o endereço do subdomínio em allowed_hosts.
7. Confira no painel da hospedagem: PHP 8.0 ou mais novo, com as extensões curl e fileinfo.
   Para os exames, upload_max_filesize de pelo menos 6M e post_max_size de pelo menos 20M.
8. Teste com um cadastro fictício e depois apague a ficha de teste no Notion.

## Como cada resposta entra no Notion
Cada pergunta vai para a coluna de mesmo texto da tabela Clientes. Nenhuma coluna foi criada ou alterada.
O aceite do uso dos dados fica no corpo da ficha, com data e hora. Os exames entram no corpo da ficha.
O CPF é opcional e vai para a coluna CPF da tabela Clientes (usado na nota fiscal).

## Proteções
Chave só no servidor, campo-armadilha contra robôs, tempo mínimo de preenchimento, limite de 5 envios
por hora por IP, validação de tipo real do arquivo (JPG, PNG, WebP e PDF, até 3 arquivos) e recusa de origem diferente do subdomínio.

## Limites conhecidos
- O envio de exames depende do limite de arquivo do seu plano do Notion (5 MB por arquivo no plano gratuito).
  Se o exame falhar, a ficha é salva mesmo assim e o cliente é avisado.
- O texto do aceite (LGPD) é um modelo simples. Vale revisar com quem cuida da parte jurídica do consultório.
- O envio de exames não foi testado contra o Notion real, só contra um Notion simulado.
