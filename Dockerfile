FROM zabbix/zabbix-web-nginx-pgsql:7.0.27-centos2

USER root

# 安装 PHP SNMP 扩展和 findutils
RUN microdnf install -y php-snmp findutils && \
    microdnf clean all && \
    rm -rf /var/cache/yum/* /tmp/* /var/tmp/*

# 拷贝所有模块到 Zabbix 模块目录
COPY ui/modules /usr/share/zabbix/modules/

# 优化：改属主为 zabbix，目录 755 文件 644
RUN rm -rf /usr/share/zabbix/modules/zabbix_demo_hello \
           /usr/share/zabbix/modules/说明文档.md && \
    chown -R zabbix:zabbix /usr/share/zabbix/modules && \
    find /usr/share/zabbix/modules -type d -exec chmod 755 {} \; && \
    find /usr/share/zabbix/modules -type f -exec chmod 644 {} +
