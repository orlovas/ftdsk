# Vietinis SFTP serveris vietoje Hetzner Storage Box (D-110). Tik OpenSSH su internal-sftp ir uždarytas
# kataloge: jokio shell. Savas atvaizdas, nes populiarus atmoz/sftp Docker Hub žymų sąraše turi tik linux/amd64,
# o Sergej Mac yra arm64; alpine yra oficialus ir daugiaarchitektūris.
FROM alpine:3.22

# Slaptažodis ateina iš compose (SFTP_PASSWORD) ir turi sutapti su ARCHIVE_PASSWORD faile .env.example.
# Chroot katalogas turi priklausyti root, rašoma tik „archive“ (OpenSSH reikalavimas). sshd_config perrašomas
# visas: atsiųstame faile jau yra eilutė „Subsystem sftp“, o antras tos pačios pavadinimo apibrėžimas sshd paleidimą nutraukia.
RUN apk add --no-cache openssh-server openssh-sftp-server \
    && adduser -D -h /home/ftdsk -s /sbin/nologin ftdsk \
    && chown root:root /home/ftdsk \
    && chmod 755 /home/ftdsk \
    && mkdir /home/ftdsk/archive \
    && chown ftdsk:ftdsk /home/ftdsk/archive \
    && printf '%s\n' \
        'PasswordAuthentication yes' \
        'PermitRootLogin no' \
        'AllowUsers ftdsk' \
        'Subsystem sftp internal-sftp' \
        'Match User ftdsk' \
        '    ChrootDirectory /home/ftdsk' \
        '    ForceCommand internal-sftp' \
        '    AllowTcpForwarding no' \
        > /etc/ssh/sshd_config

EXPOSE 22

CMD ["sh", "-c", "ssh-keygen -A && echo \"ftdsk:${SFTP_PASSWORD:?}\" | chpasswd && exec /usr/sbin/sshd -D -e"]
