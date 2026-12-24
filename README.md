# MozChat
**Aproximando pessoas, sem fronteiras.** Plataforma de mensagens em PHP + MySQL para XAMPP.

> Estado: versão de desenvolvimento, para testes locais. Os testes PHP correm automaticamente no GitHub (secção 28) e os resultados reais ficam no separador **Actions**. Não use dados reais.

## Índice
1. Requisitos e links
2. Instalação
3. Configuração
4. E-mail
5. Tempo real
6. Chamadas
7. Como usar
8. Testes
9. Problemas comuns
10. Estrutura do projeto
11. Base de dados e cópias de segurança
12. API
13. Segurança e limitações
14. Estado das etapas
15. a 27. Android, serviços, produção, guias e verificação de contas (ver as secções)
28. Publicar no GitHub

## 1. Requisitos e links
| Ferramenta | Para quê | Link |
|---|---|---|
| XAMPP (PHP 8.1+) | Apache, PHP e MariaDB | https://www.apachefriends.org/download.html |
| Chrome ou Firefox | Aplicação Web | https://www.google.com/chrome/ · https://www.mozilla.org/firefox/ |
| Palavra-passe de aplicação Google | Enviar e-mails | https://myaccount.google.com/apppasswords |
| LiveKit Server | Chamadas de grupo | https://github.com/livekit/livekit/releases |
| Documentação LiveKit | Ajuda | https://docs.livekit.io |
| coturn (TURN) | Chamadas entre redes (produção) | https://github.com/coturn/coturn |
| Android Studio | Etapa 4 | https://developer.android.com/studio |
| Manual do PHP | Referência | https://www.php.net/manual/pt_BR/ |

Extensões PHP necessárias (em `C:\xampp\php\php.ini`): `pdo_mysql`, `openssl`, `fileinfo`, `curl`, `mbstring`.
Para ficheiros até 10 MB: `upload_max_filesize` e `post_max_size` de pelo menos `12M`. Reinicie o Apache depois de alterar.

## 2. Instalação
1. Instale o XAMPP.
2. Extraia a pasta `mozchat` para `C:\xampp\htdocs\`.
3. No painel do XAMPP, inicie **Apache** e **MySQL**.
4. Se o MySQL tiver palavra-passe, faça primeiro a secção 3.
5. Abra o CMD:
```
cd C:\xampp\htdocs\mozchat
C:\xampp\php\php.exe database\install.php
```
6. Abra http://localhost/mozchat/public/
7. Verifique: http://localhost/mozchat/public/api.php?r=health (esperado: `"status":"ok"`).

**Actualizar:** faça uma cópia de segurança, extraia o ZIP novo por cima, volte a executar `install.php` e prima Ctrl+F5 no navegador. O `config.php` não vem no ZIP, por isso não é substituído.

## 3. Configuração
Copie `config\config.example.php` para `config\config.php`.

| Chave | Significado |
|---|---|
| `db` | servidor, porta, nome, utilizador e palavra-passe do MySQL |
| `debug` | `true` mostra erros no ecrã (apenas em testes) |
| `smtp` | servidor de e-mail |
| `livekit` | opcional: `['url'=>'ws://127.0.0.1:7880','key'=>'devkey','secret'=>'secret']` |

Nunca envie o `config.php` a ninguém: tem palavras-passe.

## 4. E-mail (verificação e recuperação)
1. Na conta Google, active a verificação em dois passos.
2. Crie uma palavra-passe de aplicação (link acima).
3. No `config.php`, preencha `smtp` com o seu Gmail (`user`) e essa palavra-passe (`pass`). Mantenha `smtp.gmail.com` e porta `465`.
4. Teste: `C:\xampp\php\php.exe tests\email.php`
5. O e-mail é opcional e serve para recuperar contas antigas e para o aviso aos administradores. **Definições > Associar e-mail**. Só um e-mail verificado permite usar **Esqueci a palavra-passe**.
6. Sem e-mail verificado não se entra na aplicação (`'require_email_verification'`, por omissão ligado). **Para correr `tests\teste.php` ponha `false` temporariamente.**
7. O Gmail gratuito tem um limite diário de envios baixo, adequado a testes.

Os códigos expiram em 15 minutos, com 5 tentativas e 3 envios por cada 15 minutos.

## 5. Tempo real (WebSocket)
Numa janela do CMD, na pasta do projeto:
```
C:\xampp\php\php.exe bin\websocket.php
```
Deixe-a aberta. Usa a porta 8090, só no próprio computador. Sem ele, a Web actualiza a cada 3 segundos.

## 6. Chamadas
**Entre duas pessoas:** abra a conversa e clique em **Voz** ou **Vídeo**. A outra pessoa recebe uma pergunta para atender. Usa WebRTC com um servidor STUN público da Google.

**Em grupo:**
1. Descarregue o LiveKit Server para Windows e extraia.
2. Execute `livekit-server.exe --dev` nessa pasta.
3. Cada membro abre o grupo e clica em **Chamada de grupo**.

O navegador carrega a biblioteca LiveKit da Internet (cdn.jsdelivr.net).
Câmara e microfone só funcionam em `localhost` ou com HTTPS. A chave `devkey`/`secret` serve **só para testes**.

## 7. Como usar
| Quero | Faço |
|---|---|
| Criar conta | E-mail, telefone (84 123 4567 ou +258...) e palavra-passe (8+). Depois: código do e-mail e, só então, nome e foto |
| Entrar noutro aparelho | E-mail ou telefone + palavra-passe: as conversas e grupos aparecem de novo |
| Iniciar conversa | Escrever o utilizador ou telefone com +258 e **Nova conversa** |
| Criar grupo | Procurar uma pessoa e **Novo grupo com esta pessoa** |
| Entrar num grupo | **Entrar com convite** |
| Gerir grupo | Abrir o grupo e **Opções** |
| Responder, reagir, editar, apagar | Clicar na mensagem |
| Mensagem temporária ou ver uma vez | Escolher o tipo ao lado da caixa de texto (só texto) |
| Enviar ficheiro | Escolher o ficheiro e **Enviar**. Imagens, vídeos (MP4, WebM, MOV), áudio, PDF, texto e documentos Office. Até 1 MB directo; **até 50 MB por partes** |
| Mensagem de voz | 🎤 para gravar, ⏹ para parar e enviar |
| Escolher microfone, câmara e altifalante | **Dispositivos** |
| Estados, canais, comunidades, contactos | Botões do menu |
| Arquivar, silenciar, favorita | Abrir a conversa e **Opções** |
| Terminar outra sessão | **Definições** |
| Tema, fundo, sons, inglês, notificações, limpar cache | **Preferências** |
| Usar sem ligação | As últimas conversas abertas ficam visíveis (só leitura). Sair apaga-as |

Para testar sozinho, use uma janela normal e uma anónima, com duas contas.

## 7.1 Como funciona a entrada
1. **Sem sessão, abre logo o ecrã do número de telefone** (logótipo, país com bandeira e indicativo, número, **Seguinte**). Moçambique (+258) vem escolhido.
2. Segue-se **Verifica o teu número**, com seis campos para o código, temporizador de 10 minutos e "Reenviar código".
3. **O MozChat não envia SMS.** O administrador vê o pedido no painel (**Verificação de contas**), aprova-o e partilha o código manualmente (secção 27).
4. Ao escrever os 6 dígitos, a verificação é automática. Conta nova: pede **nome** e **fotografia** e entra. Conta existente: entra directamente e as conversas e grupos aparecem.
5. A entrada com e-mail e palavra-passe das contas antigas continua disponível ("Entrar com e-mail e palavra-passe").
6. Quando a cifra de ponta a ponta existir no aparelho novo, o histórico antigo só se lê com a palavra-passe da cópia das chaves (secção 19).

## 7.2 Etapa 5: multimédia
- **Pré-visualização:** fotografias aparecem na conversa; áudio e vídeo têm botão de reprodução; outros ficheiros descarregam-se.
- **Envio retomável:** ficheiros acima de 1 MB vão em partes de 512 KB. Se a ligação cair, escolha **o mesmo ficheiro** outra vez e o envio continua onde parou. Os envios abandonados apagam-se ao fim de 2 dias.
- **Limites:** 50 MB. O tipo é verificado no servidor pelo conteúdo, não pelo nome.
- **Documentos Office:** alguns `.docx`/`.xlsx` são detectados como ZIP e recusados; PDF funciona sempre.
- **Android:** grava e envia mensagens de voz (m4a); as mensagens de áudio recebidas descarregam-se para ouvir noutra aplicação. Ainda não há leitor interno nem envio por partes no Android (limite de 10 MB).
- **Testes entre plataformas** (Android para Web e Web para Android) fazem-se à mão: envie texto, foto, voz e vídeo nos dois sentidos e confirme a entrega e a leitura.

## 8. Testes
Com Apache e MySQL ligados:
```
C:\xampp\php\php.exe tests\teste.php
```
Cada linha deve mostrar `OK`. O teste cria contas fictícias e não cobre todas as funções (e-mail, chamadas e interface testam-se à mão).

## 9. Problemas comuns
| Problema | Solução |
|---|---|
| Apache não arranca | Outro programa usa a porta 80 (ex.: Skype ou IIS). Feche-o ou mude a porta |
| "sem base de dados" ou "Erro interno" | Ligue o MySQL, confirme o `config.php` e veja `storage\logs` |
| Estado "incompleto" | Execute `install.php` (a migração 009 cria as tabelas da verificação) |
| "O servidor não respondeu como esperado (código 500)" | O PHP falhou. 1) `C:\xampp\php\php.exe tests\diagnostico.php` diz o que falta. 2) Abra `.../public/api.php?r=health`: deve mostrar `"status":"ok"` e `"migracao_009":true`. 3) Veja a última linha de `storage\logs\app-AAAA-MM-DD.log` |
| "A base de dados precisa de ser actualizada" | Execute `database\install.php` |
| "Não foi possível ligar à base de dados" | Ligue o MySQL e confirme `config.php` |
| Erro 404 | Confirme a pasta `C:\xampp\htdocs\mozchat` e use `/public/` no endereço |
| E-mail falha | Use a palavra-passe de aplicação e active `openssl` |
| Ficheiro recusado | Tipo não permitido, mais de 10 MB ou limites do `php.ini` |
| Ecrã antigo | Ctrl+F5 |
| Câmara não abre | Autorize no navegador e use `localhost` |
| Chamada de grupo falha | Confirme o LiveKit aberto e a Internet |

## 10. Estrutura
```
bin/            servidor WebSocket
config/         configuração
database/       schema.sql, migrações 002-008, install.php
deploy/         Caddyfile e livekit.yaml (produção com Docker)
scripts/        instalar, backup, restaurar, atualizar, empacotar
Dockerfile, docker-compose.yml, .env.example
documentation/  progresso e rotas
public/         única pasta acessível pela Web (index, api, assets)
src/            código da API
storage/        ficheiros enviados e logs (bloqueado)
tests/          testes
```

## 11. Base de dados e cópias de segurança
MariaDB, base `mozchat`. Pode vê-la em http://localhost/phpmyadmin
Cópia:
```
C:\xampp\mysql\bin\mysqldump.exe -u root --result-file=mozchat.sql mozchat
```
Restaurar (no phpMyAdmin: criar a base `mozchat` e usar **Importar**). Copie também `storage\uploads` e `config\config.php`.

## 12. API
Endereço: `public/api.php?r=ROTA`. Sessão no cabeçalho `X-Auth-Token`. POST em JSON (ficheiros em multipart). Erros: `{"error":"..."}`.

| Área | Rotas |
|---|---|
| account | `account.delete`, `account.export` |
| block | `block` |
| calls | `calls`, `calls.answer`, `calls.end`, `calls.group`, `calls.incoming`, `calls.start`, `calls.state` |
| channels | `channels`, `channels.create`, `channels.file`, `channels.follow`, `channels.followers`, `channels.post`, `channels.posts`, `channels.react`, `channels.report`, `channels.unfollow` |
| communities | `communities`, `communities.add_group`, `communities.add_member`, `communities.announce`, `communities.announcements`, `communities.create` |
| contacts | `contacts`, `contacts.add`, `contacts.remove` |
| conversations | `conversations`, `conversations.flags`, `conversations.open` |
| devices | `devices`, `devices.remove` |
| email | `email.set`, `email.verify` |
| files | `files.get`, `files.send` |
| groups | `groups`, `groups.add`, `groups.approve`, `groups.create`, `groups.history`, `groups.invite`, `groups.join`, `groups.members`, `groups.photo`, `groups.photo.get`, `groups.remove`, `groups.requests`, `groups.role`, `groups.update` |
| health | `health` |
| login | `login` |
| logout | `logout` |
| me | `me` |
| media | `media` |
| messages | `messages`, `messages.delete`, `messages.edit`, `messages.flag`, `messages.flagged`, `messages.forward`, `messages.open`, `messages.react`, `messages.read`, `messages.send` |
| notifications | `notifications`, `notifications.read` |
| password | `password.change` |
| phone | `phone.change` |
| privacy | `privacy`, `privacy.update` |
| profile | `profile.update` |
| recover | `recover.request`, `recover.reset` |
| register | `register` |
| search | `search` |
| status | `status`, `status.delete`, `status.file`, `status.post`, `status.view`, `status.views` |
| sync | `sync` |
| unblock | `unblock` |
| users | `users.find` |

## 13. Segurança e limitações
**Existe:** palavras-passe com Argon2id, sessões com token guardado em hash, consultas preparadas, limite de tentativas de login, pastas internas bloqueadas, política CSP.

**Não existe ainda:**
- Cifra de ponta a ponta completa: só as **mensagens de texto das conversas privadas na Web** são cifradas (secção 19). Grupos, ficheiros, estados e canais ainda não.
- HTTPS (Etapa 8).
- Envio automático de SMS: não existe (a verificação do número é manual, pelo administrador).
- Limites contra abuso no registo e nas mensagens.

Não publique na Internet nesta fase.

## 14. Estado das etapas
| Etapa | Estado |
|---|---|
| 1. Fundação | Código feito, por testar |
| 2. Backend e base de dados | Código feito, por testar |
| 3. Web | Código quase completo, por testar. Falta: tradução inglesa completa, histórico de chamadas de grupo, notificações com o navegador fechado (push) |
| 4. Android | Em curso, por compilar |
| 5. Comunicação, multimédia e chamadas | Código quase completo, por testar. Falta: leitor e envio por partes no Android, chamadas de grupo no Android |
| 6. Segurança e painel | Código feito (Web, Android, servidor), por testar. Falta: cifra de grupos e de ficheiros |
| 7. Testes e otimização | Testes escritos; só o da cifra Web foi executado (8/8). O resto tem de correr na sua máquina (secção 24) |
| 8. Finalização e publicação | Guias, scripts e Docker Compose escritos, **por testar** (secções 20 a 25) |

## 15. Android: gerar o APK no GitHub
1. Crie conta em https://github.com e instale o GitHub Desktop: https://desktop.github.com
2. **File > Add local repository**, escolha a pasta `mozchat`, crie o repositório e publique-o como **privado**.
3. No site, abra **Actions > APK Android** (ou **Run workflow**).
4. No fim (ícone verde), descarregue o artefacto `mozchat-apk-teste`, extraia e instale o `app-debug.apk` no telemóvel.

O `.gitignore` impede o envio do `config.php`, dos logs e dos ficheiros dos utilizadores. Confirme antes de publicar.

**Ligar o telemóvel ao XAMPP:** mesma rede Wi-Fi; no PC execute `ipconfig` e use o IPv4: `http://SEU_IP/mozchat/public`; permita o Apache na firewall (apenas rede privada). HTTP serve só para testes.

**A app Android tem abas em baixo (Conversas, Estados, Canais, Chamadas), barra verde e balões com horas e vistos. Já tem:** registo, entrada, conversas e grupos, mensagens, ficheiros até 10 MB, reagir, apagar, perfil e estados de texto. Canais, comunidades, entrada por convite, notificações com a app aberta, vistos e tema escuro. Chamadas 1:1 (com a conversa aberta), leitura offline (Room) e membros de grupos. **Falta:** toque fora da conversa, chamadas de grupo, push.
Documentação: https://docs.github.com/actions

## 16. APK de release (assinado)
1. No PC (o `keytool` vem com o Java/Android Studio), crie a chave e **guarde-a em local seguro**:
```
keytool -genkeypair -v -keystore mozchat.jks -alias mozchat -keyalg RSA -keysize 4096 -validity 10000
certutil -encode mozchat.jks mozchat.b64
```
2. No GitHub: **Settings > Secrets and variables > Actions**. Crie `KEYSTORE_BASE64` (conteúdo de `mozchat.b64` sem as linhas BEGIN/END) e `KEYSTORE_PASSWORD`.
3. **Actions > APK Release > Run workflow**.

O APK de release só aceita servidores **HTTPS**; para o XAMPP local use o APK de teste. Nunca envie o `.jks` para o repositório.

## 17. Serviços que precisam de conta ou activação
O código já está feito. Falta só criar as contas e colocar as chaves. **Nunca coloque chaves no GitHub público.** Tudo o que é secreto fica em `config\config.php` (que o `.gitignore` não envia).

| Serviço | Para quê | Custo | Estado do código |
|---|---|---|---|
| Firebase (FCM) | Notificações com a app fechada | Gratuito | Servidor feito; Android: dependência incluída |
| TURN | Chamadas entre redes diferentes | Gratuito (poucos GB) ou servidor próprio | Servidor e Web feitos; Android usa só STUN |
| Cloudflare Tunnel | HTTPS temporário para testar com telemóvel | Gratuito | Sem código |
| GitHub Secrets | Assinar o APK de release | Gratuito | Feito (secção 16) |
| Gmail | E-mails | Gratuito | Feito (secção 4) |

### 17.1 Notificações push (Firebase)
1. https://console.firebase.google.com > **Criar projecto**.
2. Adicione uma app Android com o nome de pacote `mz.mozchat`.
3. Descarregue `google-services.json` e coloque-o em `android\app\`. Faça commit: é configuração do cliente, não é segredo. O APK só activa o Firebase se este ficheiro existir.
4. **Definições do projecto > Contas de serviço > Gerar nova chave privada.** Guarde o ficheiro como `config\firebase.json` (segredo, não vai para o GitHub).
5. No `config.php`: `'fcm' => ['project_id' => 'ID_DO_PROJECTO', 'service_account' => 'config/firebase.json']`
6. A mensagem push diz apenas "Nova mensagem", sem o conteúdo.
7. Os telemóveis precisam de acesso à Internet e o servidor tem de estar acessível por eles (secção 17.3).

### 17.2 TURN
- **Mais simples:** criar conta num serviço com nível gratuito de TURN (por exemplo https://www.metered.ca; confirme o limite actual) e copiar o endereço, utilizador e credencial para `'turn' => ['urls' => 'turn:SERVIDOR:3478', 'username' => '...', 'credential' => '...']`.
- **Próprio:** instalar o coturn num servidor Linux com IP público: https://github.com/coturn/coturn
- Sem TURN, as chamadas funcionam na mesma rede, mas podem falhar entre redes diferentes.

### 17.3 HTTPS temporário para testar com telemóvel
A câmara, o microfone e as notificações do navegador exigem HTTPS fora do `localhost`.
1. Instale o cloudflared: https://developers.cloudflare.com/cloudflare-one/connections/connect-networks/downloads/
2. Execute: `cloudflared tunnel --url http://localhost`
3. Use o endereço `https://....trycloudflare.com/mozchat/public/` no telemóvel (o endereço muda de cada vez).
4. O WebSocket (`ws://localhost:8090`) e o LiveKit local não passam pelo túnel, por isso estes funcionam só no PC. Para os usar fora, serão precisos um servidor e domínio próprios (Etapa 8).
5. É um túnel público: use apenas dados de teste e termine-o ao acabar.

### 17.4 Servidor real (Etapa 8)
Certificado HTTPS gratuito: Let's Encrypt (https://letsencrypt.org). Para um servidor, há fornecedores com nível gratuito (por exemplo Oracle Cloud "Always Free": https://www.oracle.com/cloud/free/), que normalmente pedem cartão de verificação; confirme as condições actuais antes de contar com isso. Um domínio próprio costuma ter custo.

## 18. Custo zero: o que é gratuito neste projecto
| Parte | Solução gratuita |
|---|---|
| Servidor local | XAMPP |
| Verificação e recuperação | E-mail por Gmail (limite diário) |
| Notificações push | Firebase Cloud Messaging |
| Chamadas de grupo | LiveKit (código aberto, no seu computador) |
| Chamadas entre redes | TURN de nível gratuito (secção 17.2) |
| Compilar o APK | GitHub Actions (repositório privado tem minutos mensais limitados; um repositório público não tem esse limite, mas então nunca publique segredos nem dados) |
| HTTPS para testes | Cloudflare Tunnel |
| Instalação no telemóvel | Ficheiro APK directo (publicar na Google Play tem uma taxa única) |

Os limites dos planos gratuitos mudam: confirme-os nos sites antes de depender deles.

## 19. Etapa 6: segurança e painel administrativo
### 19.1 Cifra de ponta a ponta (o que é e o que não é)
**O que faz:** nas conversas **privadas**, no navegador, o texto é cifrado antes de sair e só é aberto no aparelho de quem recebe. O servidor guarda apenas texto ilegível. Usa só funções padrão do navegador (Web Crypto): ECDH P-256, HKDF-SHA-256 e AES-256-GCM, com o número da conversa como dado autenticado.

**O que NÃO faz (limitações reais):**
- Não é o protocolo Signal: **não tem sigilo para o futuro**. Se uma chave privada for roubada, as mensagens antigas dessa conversa podem ser abertas.
- **Grupos, ficheiros, fotos, voz, estados e canais não são cifrados** ainda. O texto das mensagens dos grupos fica legível no servidor.
- **O Android cifra e decifra** as conversas privadas com a mesma construção da Web, mas essa compatibilidade **ainda não foi testada** entre os dois: é o primeiro teste a fazer (envie texto da Web para o Android e vice-versa). A chave privada fica no Android cifrada com o Keystore.
- Quem tem acesso ao servidor pode, em teoria, trocar a chave pública de alguém. Defesa: compare o **Código de segurança** (Opções da conversa) com a outra pessoa.
- Metadados (quem fala com quem, quando) continuam visíveis ao servidor.
- A chave fica no navegador (IndexedDB) e pode ser exportada por um script malicioso; a política CSP reduz esse risco.
- Esta cifra **não foi auditada** por especialistas. Não a use para proteger informação realmente sensível.

**Chaves:** ao entrar pela primeira vez cria-se um par de chaves e pede-se uma **palavra-passe da cópia das chaves** (diferente da palavra-passe da conta). A cópia fica cifrada no servidor, que não a consegue abrir. Num aparelho novo, essa palavra-passe recupera as conversas antigas. Sem ela, as mensagens cifradas antigas perdem-se. **Segurança** no menu permite refazer a cópia.
Se o destinatário ainda não tem chaves, o MozChat pergunta antes de enviar **sem cifra**.

### 19.2 Painel administrativo
1. Execute `C:\xampp\php\php.exe database\install.php` e depois `C:\xampp\php\php.exe bin\criar-admin.php o-seu-email@exemplo.com`.
2. Abra http://localhost/mozchat/public/admin/
3. Funções: **superadmin** (tudo) e **moderator** (utilizadores e denúncias).
4. Inclui: dashboard, utilizadores (suspender e reactivar), denúncias, administradores, auditoria, abrir ou fechar registos e monitorização.
5. **O painel nunca mostra o conteúdo das mensagens**, só contagens. Todas as acções ficam na auditoria.
6. Em produção, proteja o endereço `/admin/` (por exemplo só por VPN ou lista de IPs).

### 19.3 Protecção contra spam e abuso
- Máximo de 60 mensagens por minuto por utilizador.
- Máximo de 5 registos por hora por endereço IP.
- 10 falhas de login (utilizadores) ou 5 (administradores) em 15 minutos bloqueiam o endereço.
- Qualquer utilizador pode denunciar utilizadores e canais; o painel mostra quem tem 3 ou mais denúncias.

## 20. Produção
A produção precisa de um servidor com endereço público e de um **domínio** (o domínio costuma ter custo). Escolha uma via:

**Via A (recomendada): Linux com Docker Compose.** Ficheiros: `Dockerfile`, `docker-compose.yml`, `.env.example`, `deploy/`. Usa Caddy (HTTPS automático e gratuito), MariaDB, o servidor web, o WebSocket, o LiveKit e o coturn.
1. Instale o Docker no servidor: https://docs.docker.com/engine/install/
2. Crie dois registos DNS para o servidor: `chat.exemplo.com` e `livekit.chat.exemplo.com`.
3. Abra no firewall: TCP 80, 443, 3478, 7881 e UDP 3478, 49160-49200, 50000-50100.
4. Copie o projeto para o servidor, `cp .env.example .env` e preencha **todas** as palavras-passe e chaves com valores novos e longos. Se mudar o e-mail ou outros dados depois, volte a executar `docker compose up -d`.
5. `docker compose up -d --build` (a base de dados é criada pelo serviço `instalar`).
6. Crie o administrador: `docker compose exec web php bin/criar-admin.php o-seu-email@exemplo.com`
7. Abra `https://chat.exemplo.com` e `https://chat.exemplo.com/admin/`.
8. Para as notificações push, coloque `config/firebase.json` no servidor e defina `MOZ_FCM_PROJECT` e `MOZ_FCM_FILE` no `docker-compose.yml`.

**Via B: Apache + PHP + MariaDB** num servidor próprio. Aponte o `DocumentRoot` para a pasta `public`, active HTTPS (Let's Encrypt: https://letsencrypt.org), copie `config.php`, execute `database/install.php` e mantenha `bin/websocket.php` a correr como serviço.

**Lista de segurança antes de abrir ao público:**
- HTTPS obrigatório; `display_errors` desligado; `config.php` e `.env` só legíveis pelo servidor.
- Chaves do LiveKit e palavras-passe do TURN e da base de dados **novas** (nunca `devkey`/`secret`).
- `'require_email_verification'` ligado.
- Proteger `/admin/` (VPN ou lista de IPs) e usar palavras-passe longas.
- Ter uma política de privacidade e termos de uso (obrigatório nas lojas de aplicações).
- Lembrar que a cifra **não está completa nem auditada** (secção 19): não prometa privacidade total aos utilizadores.
- Os ficheiros Docker **não foram executados** por quem os escreveu. Espere pequenos ajustes (por exemplo nas opções do LiveKit: https://docs.livekit.io).

## 21. Guia de publicação
- **Web:** é a pasta `public` mais `src`, `database`, `bin`. `scripts\empacotar.bat` cria `mozchat-web.zip` (build Web).
- **APK de teste:** GitHub **Actions > APK Android** (secção 15).
- **APK de release:** secção 16. Deve apontar para o servidor com HTTPS.
- **Google Play:** exige conta de programador (tem uma taxa única; confirme o valor actual em https://play.google.com/console), política de privacidade, ícone, capturas e declaração de segurança dos dados. Sem a loja, pode distribuir o APK directamente (o utilizador tem de permitir "instalar de fontes desconhecidas").
- **Nome e imagem:** o MozChat tem identidade própria. Não use nomes, logótipos ou ícones de outras aplicações.

## 22. Cópias de segurança
**O que guardar:** a base de dados, a pasta `storage/uploads` e o `config.php`/`.env`. As chaves privadas dos utilizadores **não** estão no servidor (só cópias cifradas por palavra-passe).
- **XAMPP:** `scripts\backup.bat` cria uma pasta `backup-AAAAMMDD`.
- **Docker:** `./scripts/backup.sh`. Restaurar: `./scripts/restaurar.sh backup-AAAAMMDD-HHMM`.
- Regra 3-2-1: 3 cópias, 2 suportes diferentes, 1 fora do local. Agende (Agendador de Tarefas no Windows ou `cron` no Linux) e **teste restaurar** pelo menos uma vez.
- Guarde as cópias protegidas: contêm dados dos utilizadores.

## 23. Manutenção
| Tarefa | Frequência |
|---|---|
| Ver o painel (Monitorização) e `storage/logs` | semanal |
| Cópia de segurança e teste de restauro | semanal / mensal |
| Actualizar o PHP, MariaDB, XAMPP ou imagens Docker (`docker compose pull`) | mensal |
| Rever denúncias e administradores | semanal |
| Apagar logs antigos (`storage/logs`) e sessões expiradas | mensal |
| Renovar certificados (Caddy renova sozinho) | automático |
| Rodar chaves e palavras-passe de serviços | anual ou após suspeita |
| Ver o espaço em disco (ficheiros enviados) | semanal |
Sessões e códigos expirados podem apagar-se com SQL: `DELETE FROM user_sessions WHERE expires_at<NOW(); DELETE FROM email_codes WHERE expires_at<NOW();`

## 24. Testes e relatório
**Como correr tudo** (Apache e MySQL ligados, Node.js instalado: https://nodejs.org):
```
C:\xampp\php\php.exe tests\executar-tudo.php
```
Gera `documentation\relatorio-testes.md` com os resultados reais. Cada teste também corre sozinho: `tests\unit.php`, `tests\teste.php`, `tests\seguranca.php`, `tests\desempenho.php`, `node tests\crypto.test.mjs`.
No GitHub, o fluxo **APK Android** corre também os testes Android, o da cifra e a sintaxe do JavaScript.

| Categoria pedida | Como é coberta |
|---|---|
| Unitários | `tests/unit.php`, `tests/crypto.test.mjs`, `ObjectsTest.kt` |
| Integração e API | `tests/teste.php` |
| Mensagens, sincronização, uploads | `tests/teste.php` (texto, edição, ficheiro, estados) |
| Permissões e segurança | `tests/seguranca.php` (acessos, injecção SQL, ficheiros disfarçados, pastas internas, limites) |
| Criptografia | `tests/crypto.test.mjs` (Web, **executado: 8 em 8**) |
| Desempenho | `tests/desempenho.php` |
| Android | testes do Gradle + **manual** (instalar o APK e usar) |
| Web e responsividade | **manual**: janela do navegador de 360 px a 1400 px, tema claro e escuro |
| Chamadas, notificações | **manual**: duas contas, dois aparelhos, mesma rede e redes diferentes (com TURN) |
| Android para Web e Web para Android | **manual**: texto, fotos, voz, vídeo e a **cifra nos dois sentidos** |

Se um teste falhar, o relatório mostra a saída. Envie-ma ou abra um problema, corrija e volte a correr: **não ignore falhas**.

## 25. Actualização
1. Faça a cópia de segurança (secção 22).
2. Substitua os ficheiros pela versão nova. Mantenha `config.php` e `storage`.
3. Execute a migração: `scripts\atualizar.bat` (XAMPP) ou `./scripts/atualizar.sh` (Docker). As migrações são seguras para repetir.
4. Corra os testes (secção 24).
5. Avise os utilizadores para actualizarem o APK. Peça Ctrl+F5 na Web.

## 26. Entrega (lista da Etapa 8)
| Item pedido | Onde está |
|---|---|
| Código-fonte, Backend, Web, Painel, Base de dados, Migrações | Este repositório (`src`, `public`, `public/admin`, `database`) |
| Aplicação Android, APK de teste e de release | `android/` e `.github/workflows` |
| Docker Compose, configuração de produção | `docker-compose.yml`, `deploy/`, `.env.example`, secção 20 |
| Scripts de instalação | `scripts/` |
| Build Web | `scripts\empacotar.bat` |
| Guias de publicação, backups, manutenção, actualização | Secções 21, 22, 23 e 25 |
| **Diferença face ao documento original** | PHP + MySQL no XAMPP em vez de NestJS, PostgreSQL, Redis e MinIO, por tua escolha; WebRTC em vez de SFU próprio (LiveKit) |

## 27. Verificação de contas por código (manual, sem SMS)
**Princípio:** o MozChat gera um código de 6 dígitos, mas **não o envia**. O administrador consulta-o no painel e partilha-o com o dono do número. Não há serviços de SMS, pagos ou não. Nada é "dado como enviado": o painel só regista que o administrador **abriu** a partilha.

### 27.1 Fluxo
1. O utilizador indica o número e vê "O código será enviado por SMS. Aguarde." (texto pedido), com o temporizador a contar.
2. O pedido aparece em **Verificação de contas** como *pendente*. Os administradores com permissão recebem um **e-mail** (se o SMTP estiver configurado) com o número, a data e a validade. **O e-mail não leva o código.**
3. O administrador **aprova** (o código é mostrado) ou **rejeita**. Sem aprovação, o código **não é aceite** (o utilizador vê "O código ainda não foi enviado").
4. Partilha: **Partilhar código** (menu nativo do telemóvel: SMS, WhatsApp, etc.), **Copiar código**, **Copiar mensagem**, **Abrir SMS** ou **Abrir WhatsApp**.
5. O utilizador escreve (ou cola, ou o Android preenche) os 6 dígitos e entra.
6. **Novo código:** o administrador pode gerar outro (já aprovado). O utilizador também pode pedir outro: no mínimo 60 segundos entre pedidos, 4 por hora por número.

### 27.2 Regras do código
- 6 dígitos aleatórios, **10 minutos**, **uso único**, **5 tentativas** (depois fica bloqueado).
- Dois códigos bloqueados em 30 minutos bloqueiam o número durante 30 minutos. Há também limites por endereço IP.
- Guardado como **HMAC-SHA-256** (com chave do servidor) para validar. Para o administrador poder partilhar, guarda-se também uma cópia **cifrada (AES-256-GCM)**, **apagada** quando o código é usado, expira, é substituído ou rejeitado.
- A chave está em `otp_secret` (config) ou em `storage/otp.key` (criada sozinha). **Faça cópia dela** e nunca a envie para o GitHub.
- Códigos expirados e dados antigos são limpos automaticamente (pedidos 30 dias, histórico 1 ano).

### 27.3 Painel: VERIFICAÇÃO DE CONTAS
Mostra número, data, estado (pendente, aprovado, rejeitado, usado, expirado, bloqueado, substituído), tipo de conta (nova ou existente), validade, tempo restante e tentativas, mais o **histórico de verificações**. Actualiza sozinho de 10 em 10 segundos. Cada acção fica em `verification_logs` e na **auditoria**.
- Permissões: `otp.view` (ver a lista) e `otp.share` (aprovar, rejeitar, ver e gerar códigos). Têm-nas a função **superadmin** e a função **verifier**, pensada só para esta tarefa. Crie-a com `php bin\criar-admin.php email verifier`.
- **Aviso importante:** quem pode aprovar códigos consegue entrar em qualquer conta cujo número peça verificação. É inerente a este método. Dê a permissão a poucas pessoas de confiança, use palavras-passe longas, proteja o `/admin/` e reveja a auditoria.
- As contas criadas por código **não têm palavra-passe**. Para acções sensíveis (apagar conta, mudar o e-mail, refazer chaves) pede-se um código novo, também aprovado pelo administrador.

### 27.4 Preenchimento automático no Android
A app não pede permissão para ler SMS. Usa o Google Play Services:
- **SMS User Consent** (por omissão): quando chega um SMS com um código de 6 dígitos, o Android pergunta "Permitir?" e, ao tocar, preenche e verifica. Não precisa de configuração.
- **SMS Retriever** (totalmente automático, sem toque): precisa de que o SMS termine com o **hash da app** e comece por `<#>`. Passos:
  1. Instale o APK e abra **Estados > (fim da página)**: aparece "Hash SMS da app". Copie as 11 letras.
  2. No `config.php`: `'sms_app_hash' => 'AbCdEfGhIjK'` (ou `SMS_HASH` no Docker).
  3. A mensagem de "Partilhar código" passa a vir já nesse formato.
  4. **O hash é diferente** no APK de teste, no de release e se a app estiver na Google Play (assinatura da Play). Actualize-o para cada um.
- Só funciona em telemóveis com Google Play Services, e o SMS tem de chegar por SMS (não por WhatsApp). Senão, o utilizador escreve ou cola o código.
- **Web:** em Chrome para Android com HTTPS, o *Web OTP* preenche se definir `'public_host' => 'o-seu-dominio'` (a mensagem passa a terminar em `@dominio #código`). Nos outros navegadores, escreve-se ou cola-se.

### 27.5 Sessões e segurança
- **Web:** a sessão fica num cookie **HttpOnly**, **SameSite=Strict** e **Secure** (em HTTPS), e o JavaScript nunca vê o token. **CSRF:** cada pedido que altera dados leva um cabeçalho `X-CSRF-Token` igual ao cookie, e a origem é verificada. O WebSocket usa o mesmo cookie e verifica a origem. O painel do administrador usa o mesmo esquema.
- **Android:** token enviado em cabeçalho (os cookies não se aplicam).
- Sessões de 30 dias (administradores: 8 horas), apagadas automaticamente depois de expirarem. **Sair** apaga a sessão e os cookies. **Estados > Definições** lista os aparelhos e deixa terminá-los.
- Limites: pedidos de código (por número e por IP), tentativas de código, tentativas de login e registos.
- Páginas e APIs privadas respondem 401 sem sessão; a entrada exige o número verificado.

### 27.6 Alterações na base de dados (migração `database/009.sql`, segura para repetir)
| Tabela | Notas |
|---|---|
| `otp_verifications` (nova) | pedidos de código. `user_id` e `decided_by` são `BIGINT UNSIGNED`, iguais a `users.id` e `admins.id` (chaves estrangeiras com `ON DELETE SET NULL`) |
| `verification_logs` (nova) | histórico. `verification_id` e `admin_id` com chaves estrangeiras `SET NULL` |
| `users` | nova coluna `password_set` (as contas existentes ficam com 1) |
| `admin_users` | **vista** sobre `admins` (a tabela de administradores já existia; não se duplicou nem se apagou nada) |
| `admin_roles`, `admin_permissions` | nova função `verifier` e permissões `otp.view` e `otp.share` |
| `users`, `user_profiles`, `user_sessions` | já existiam e são reaproveitadas, sem alterações de estrutura |
Para o instalador: `C:\xampp\php\php.exe database\install.php` aplica tudo. Nada é apagado.

### 27.7 Instalação desta actualização
1. Faça a cópia de segurança (secção 22).
2. Extraia o ZIP por cima do projecto (mantém `config.php` e `storage`).
3. `C:\xampp\php\php.exe database\install.php`
4. Crie quem vai verificar: `C:\xampp\php\php.exe bin\criar-admin.php nome@exemplo.com verifier`
5. Opcional: SMTP (secção 4) para os avisos por e-mail; `sms_app_hash` e `public_host` (27.4).
6. Abra o `/admin/` > **Verificação de contas**. Peça um código na aplicação e teste o fluxo completo.
7. No GitHub, volte a compilar o APK. Os testes: secção 24 (já cobrem o fluxo do código, o bloqueio, a expiração, o cookie e o CSRF).
8. **Contas antigas** continuam a entrar com e-mail e palavra-passe, ou com o código do número.
- A opção de criar contas novas por e-mail e palavra-passe está desligada (`'legacy_register' => false`), porque não prova que o número é do utilizador.

## 28. Publicar no GitHub
**O que é o repositório:** esta pasta `mozchat` é a **raiz** do repositório. Tem o código, os testes, a documentação e os fluxos automáticos em `.github/workflows`.

**O que o GitHub faz sozinho (grátis em repositórios privados, dentro de um limite mensal de minutos):**
| Fluxo | Quando corre | O que faz |
|---|---|---|
| **Testes PHP** | a cada envio | Instala PHP 8.3 e MariaDB, aplica as migrações, arranca o servidor e executa **todos** os testes (sintaxe, unitários, API, segurança, verificação por código, cookies e CSRF, desempenho, cifra). O resultado aparece no resumo e no relatório descarregável |
| **APK Android** | a cada alteração em `android/`, `public/`, `tests/` | Compila o APK de teste e corre os testes Android, o da cifra e a verificação do JavaScript |
| **Docker** | ao mudar ficheiros de produção | Valida o `docker-compose.yml` e constrói a imagem |
| **APK Release** | manual | APK assinado (secção 16) |
| **Versão** | ao criar uma etiqueta `v1.0.0` | Cria uma *release* com o pacote Web e o APK |

### 28.1 Primeira publicação (GitHub Desktop, sem comandos)
1. Crie conta em https://github.com e instale https://desktop.github.com
2. **File > Add local repository** > escolha a pasta `mozchat`. Se pedir, clique em *create a repository*.
3. **Antes de publicar**, abra **Changes** e confirme que **não aparecem** `config.php`, `.env`, `firebase.json` nem ficheiros `.jks` (o `.gitignore` já os exclui).
4. Escreva "Primeira versão" > **Commit to main** > **Publish repository**. Marque **Keep this code private**.
5. No site, abra o repositório > **Actions**. Os fluxos começam sozinhos.

### 28.2 Com comandos (opcional)
```
git init -b main
git add .
git commit -m "Primeira versão"
git remote add origin https://github.com/SEU_UTILIZADOR/mozchat.git
git push -u origin main
```
Confirme com `git status` que `config/config.php` e `.env` não estão na lista.

### 28.3 Ler os resultados
1. **Actions > Testes PHP** > a execução mais recente.
2. Em **Summary** está a tabela "passou / FALHOU" por teste. Em **Artifacts** descarrega `relatorio-testes` (relatório completo e registos do servidor).
3. **A primeira execução pode falhar**: o código PHP nunca tinha corrido antes. É para isso que serve. Abra o passo que falhou e corrija, ou envie o relatório a quem mantém o projecto.
4. O APK fica em **Actions > APK Android > Artifacts > mozchat-apk-teste**.

### 28.4 Criar uma versão
No GitHub: **Releases > Draft a new release**, crie a etiqueta `v1.0.0` e publique. O fluxo **Versão** junta `mozchat-web.zip` e o APK de teste.

### 28.5 O que o GitHub não faz
- **Não executa o MozChat para os utilizadores.** O GitHub Pages só serve ficheiros estáticos e o MozChat precisa de PHP e MySQL. Para o pôr online, use um servidor (secção 20).
- **Segredos:** guarde-os em **Settings > Secrets and variables > Actions** (para o APK assinado) e em `config.php`/`.env` no servidor, nunca no código. Se um segredo for enviado por engano, **mude-o logo** (apagar o ficheiro não chega: fica no histórico).
- Em repositório privado há um limite mensal de minutos gratuitos; confirme em https://docs.github.com/billing. Um repositório público não tem esse limite, mas então qualquer pessoa vê o código.
- Active, se quiser, **Settings > Code security** (alertas de dependências e de segredos).
