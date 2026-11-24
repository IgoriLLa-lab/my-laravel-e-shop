---
name: document-catalog
description: Запускает документацию каталога. Делегирует субагенту catalog-writer и показывает его отчёт.
argument-hint: "[название, code или id категории; пусто — весь каталог]"
disable-model-invocation: true
---

Собери документацию каталога: $ARGUMENTS

Передай эти данные субагенту `catalog-writer` из этого плагина и покажи пользователю его отчёт.
