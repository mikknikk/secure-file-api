# Palvelinasennus (Nginx + PHP-FPM)

Tämä ohje kuvaa yhden tuotantotyyppisen asennuksen Debian- tai Ubuntu-palvelimelle. Esimerkissä käytetään Nginxiä, PHP 8.3 FPM:ää ja erillistä Unix-käyttäjää `www-data`. Sovita PHP-versionumero ja verkkotunnus omaan palvelimeesi.

Ohje ei tarkoita, että palvelin olisi automaattisesti turvallinen: TLS-varmenteet, käyttöjärjestelmän päivitykset, palomuuri ja palvelimen muu kovennus kuuluvat ylläpitoon.

## 1. Vaatimukset ja hakemistot

Tarvitset:
- tuetun Debian/Ubuntu-palvelimen;
- Nginxin ja PHP 8.3 FPM:n;
- PHP:n `fileinfo`- ja `json`-laajennukset;
- HTTPS-varmenteen palvelimen verkkotunnukselle;
- Gitin käyttöönottoa varten.

Esimerkkihakemistot:

| Käyttö | Polku |
|---|---|
| Sovelluskoodi | `/srv/secure-file-api` |
| Julkinen dokumenttijuuri | `/srv/secure-file-api/public` |
| Asetustiedosto | `/etc/secure-file-api/config.php` |
| Vastaanotetut tiedostot ja metatiedot | `/var/lib/secure-file-api` |

Vain `public/` saa olla web-palvelimen dokumenttijuuri. Asetukset ja vastaanotetut tiedostot eivät saa olla julkisesti palveltavissa.

## 2. Asenna PHP ja Nginx

Asenna jakelusi ylläpitämät paketit. Esimerkiksi PHP 8.3:n sisältävässä Debian/Ubuntu-ympäristössä:

```sh
sudo apt update
sudo apt install nginx php8.3-fpm php8.3-cli php8.3-common php8.3-fileinfo git
```

Varmista, että laajennukset ovat käytössä:

```sh
php -m | grep -E '^(fileinfo|json)$'
```

CLI:n ja FPM:n PHP-versioiden tulee olla yhteensopivia. Tarkista myös FPM:n käyttämä PHP-versio.

## 3. Asenna sovellus

```sh
sudo git clone https://github.com/mikknikk/secure-file-api.git /srv/secure-file-api
sudo chown -R root:root /srv/secure-file-api
sudo find /srv/secure-file-api -type d -exec chmod 0755 {} \\
;
sudo find /srv/secure-file-api -type f -exec chmod 0644 {} \\
;
```

Sovelluskoodin ei tarvitse olla PHP-FPM-käyttäjän kirjoitettavissa.

## 4. Luo yksityiset hakemistot ja asetukset

```sh
sudo install -d -o root -g www-data -m 0750 /etc/secure-file-api
sudo install -d -o www-data -g www-data -m 0700 /var/lib/secure-file-api
sudo install -o root -g www-data -m 0640 \\
  /srv/secure-file-api/config/config.example.php \\
  /etc/secure-file-api/config.php
```

Muokkaa asetuksia:

```sh
sudoedit /etc/secure-file-api/config.php
```

Tarkista vähintään:
- `storage_path` on `/var/lib/secure-file-api`;
- `require_https` on `true`;
- tiedostokoko ja sallitut MIME-tyypit vastaavat käyttötarvetta;
- `api_keys` sisältää vain SHA-256-tiivisteitä, ei raakamuotoisia avaimia.

### Luo lähettäjäkohtainen API-avain

```sh
php /srv/secure-file-api/bin/generate-key.php
```

Komento tulostaa raakamuotoisen avaimen ja sen SHA-256-tiivisteen. Kopioi tiiviste asetustiedoston `api_keys`-listaan esimerkiksi näin:

```php
'api_keys' => [
    [
        'id' => 'chatgpt-integration',
        'sha256' => 'PASTE_THE_64_CHARACTER_HASH_HERE',
        'permissions' => ['files:write'],
        'enabled' => true,
    ],
],
```

Tallenna raakamuotoinen avain vain kyseisen integraation suojattuun salaisuustallennukseen. Avainta ei voi palauttaa palvelimelta. Jos se katoaa tai paljastuu, luo uusi avain ja poista vanha tiiviste asetuksista.

Varmista asetustiedoston oikeudet uudelleen:

```sh
sudo chown root:www-data /etc/secure-file-api/config.php
sudo chmod 0640 /etc/secure-file-api/config.php
```

## 5. Välitä asetustiedoston polku PHP-FPM:lle

Lisää PHP-FPM:n käyttämään pool-asetustiedostoon (esimerkiksi `/etc/php/8.3/fpm/pool.d/www.conf`) seuraavat asetukset poolin sisälle:

```ini
env[SECURE_FILE_API_CONFIG] = /etc/secure-file-api/config.php
php_admin_value[upload_max_filesize] = 11M
php_admin_value[post_max_size] = 12M
php_admin_value[max_file_uploads] = 1
php_admin_value[max_execution_time] = 60
php_admin_value[max_input_time] = 60
```

Tässä esimerkissä sovelluksen oletusraja on 10 MiB. PHP:n ja Nginxin rajat ovat hieman suuremmat multipart-viestin otsakkeiden ja muun ylipään vuoksi. Jos muutat sovelluksen kokorajaa, muuta myös palvelimen rajat vastaavasti.

## 6. Määritä Nginx ja HTTPS

Luo verkkotunnukselle Nginx-palvelinasetus. Korvaa `files.example.com` omalla verkkotunnuksellasi ja varmista, että TLS-varmenteen polut ovat oikeat.

HTTP-palvelin ohjaa HTTPS:ään:

```nginx
server {
    listen 80;
    listen [::]:80;
    server_name files.example.com;
    return 301 https://$host$request_uri;
}
```

HTTPS-palvelin:

```nginx
server {
    listen 443 ssl http2;
    listen [::]:443 ssl http2;
    server_name files.example.com;

    ssl_certificate /etc/letsencrypt/live/files.example.com/fullchain.pem;
    ssl_certificate_key /etc/letsencrypt/live/files.example.com/privkey.pem;

    root /srv/secure-file-api/public;
    index index.php;
    client_max_body_size 12m;

    location / {
        try_files $uri /index.php?$query_string;
    }

    location ~ \.php$ {
        include snippets/fastcgi-php.conf;
        fastcgi_param HTTPS on;
        fastcgi_pass unix:/run/php/php8.3-fpm.sock;
    }

    location ~ /\\. {
        deny all;
    }
}
```

Ota asetus käyttöön:

```sh
sudo nginx -t
sudo systemctl reload nginx
sudo systemctl restart php8.3-fpm
```

Hanki TLS-varmenne luotetulta varmennepalvelulta (esimerkiksi Let's Encrypt) ennen kuin avaat rajapinnan integraatioille. Älä poista sovelluksen HTTPS-vaatimusta käytöstä tuotantoympäristössä.

## 7. Tarkista oikeudet ja palvelun toiminta

Tarkista:
- dokumenttijuuri on täsmälleen sovelluksen `public/`;
- PHP-FPM voi lukea asetustiedoston mutta muut käyttäjät eivät;
- vain PHP-FPM-käyttäjä voi kirjoittaa tallennushakemistoon;
- tallennushakemisto ei ole Nginxin dokumenttijuuren alla;
- palvelimen palomuuri sallii vain tarvittavat portit;
- lokit eivät sisällä API-avaimia tai tiedostosisältöjä.

Tarkista PHP-FPM:n ja Nginxin lokit, jos pyyntö palauttaa HTTP 500. Sovelluksen virhelokiin kirjoitetaan pyyntötunniste ja virhekoodi, ei tunnistetietoja tai tiedostosisältöä.

## 8. Tee oikea lähetys palvelimeen

Luo testitiedosto, aseta avain ympäristömuuttujaan turvallisesta salaisuustallennuksesta ja lähetä tiedosto:

```sh
printf 'Secure File API smoke test\\n' > /tmp/secure-file-api-test.txt
export SECURE_FILE_API_KEY='YOUR_SECRET_API_KEY'

curl --fail-with-body --show-error \\
  -H "Authorization: Bearer $SECURE_FILE_API_KEY" \\
  -F "file=@/tmp/secure-file-api-test.txt;type=text/plain" \\
  https://files.example.com/api/v1/files

unset SECURE_FILE_API_KEY
rm -f /tmp/secure-file-api-test.txt
```

Onnistuneen lähetyksen tulee palauttaa HTTP 201 ja JSON-vastauksessa tiedoston tunniste, alkuperäinen nimi, MIME-tyyppi, koko ja vastaanottoaika. Varmista palvelimella, että vastaava satunnaisniminen tiedosto ja JSON-metatieto syntyivät hakemistoon `/var/lib/secure-file-api`.

Testaa myös, että puuttuva tai väärä API-avain saa HTTP 401 -vastauksen. Älä koskaan testaa tätä lähettämällä oikeaa salaista tiedostoa.

## 9. Vastuut tiedostojen vastaanoton jälkeen

Secure File API:n vastuu päättyy tiedoston vastaanottamiseen ja tallentamiseen määritettyyn hakemistoon. Se ei toteuta vastaanotettujen tiedostojen säilytysaikoja, varmuuskopiointia, palautusta eikä poistamista.

**Integraatio tai järjestelmä, joka vastaanottaa tiedostot Secure File API:n kautta, vastaa itse** tiedostojen jatkokäsittelystä, käyttöoikeuksista, säilytyksestä, varmuuskopioinnista, palautuksesta ja poistamisesta. Sen on myös päätettävä, tarkistetaanko tiedostot haittaohjelmien varalta ennen käyttöä.

Secure File API ei poista vastaanotettuja tiedostoja automaattisesti.

## 10. Päivitykset ja palautuminen

- Päivitä sovelluskoodi hallitusti Gitistä; älä muuta tuotannon asetustiedostoa päivityksen yhteydessä.
- Vastaanottavan järjestelmän on varmuuskopioitava tiedostot ja tarvittavat metatiedot sekä testattava palautus.
- Päivitä PHP, Nginx ja käyttöjärjestelmä säännöllisesti.
- Kierrätä API-avaimet ja poista käytöstä integraatiot, joita ei enää tarvita.

## 11. Mitä tämä ohje ei tee

Tämä asennus ei sisällä haittaohjelmien tarkistusta, tiedostojen salausta levyllä, automaattista poistamista, varmuuskopiointia eikä julkista tiedostojen noutorajapintaa. Nämä eivät kuulu vastaanottokomponentin vastuulle, vaan tiedostoja käyttävän vastaanottavan järjestelmän vastuulle.
