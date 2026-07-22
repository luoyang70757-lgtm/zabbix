FROM python:3.11-alpine

RUN pip install --no-cache-dir snmpsim pysmi

COPY data/ /data/

EXPOSE 161/udp

CMD ["snmpsim-command-responder", "--data-dir=/data", "--agent-udpv4-endpoint=0.0.0.0:161", "--process-user=root", "--process-group=root"]
