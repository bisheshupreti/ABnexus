FROM docker:28-cli
RUN apk add --no-cache python3
COPY server.py /opt/server.py
EXPOSE 5050
CMD ["python3", "-u", "/opt/server.py"]
