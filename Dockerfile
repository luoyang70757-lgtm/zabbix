FROM zabbix/zabbix-web-nginx-pgsql:7.0.28-centos

USER root

# 安装 PHP SNMP 扩展和 findutils
RUN microdnf install -y php-snmp php-mbstring findutils && \
    microdnf clean all && \
    rm -rf /var/cache/yum/* /tmp/* /var/tmp/*

