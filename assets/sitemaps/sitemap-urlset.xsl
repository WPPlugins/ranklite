<?xml version="1.0" encoding="UTF-8"?>
<xsl:stylesheet version="1.0"
  xmlns:xsl="http://www.w3.org/1999/XSL/Transform"
  xmlns:url="http://www.sitemaps.org/schemas/sitemap/0.9"
  xmlns:image="http://www.google.com/schemas/sitemap-image/1.1">
<xsl:output method="html" encoding="UTF-8" />
<xsl:template match="/">
<html lang="en">
<head>
<meta charset="UTF-8"/>
<title>Sitemap</title>
<style>
  body{font-family:system-ui,-apple-system,Segoe UI,Roboto,Ubuntu,Cantarell,Noto Sans,sans-serif; margin:24px; color:#1f2937; background:#fff;}
  h1{font-size:24px; margin:0 0 16px;}
  .meta{color:#6b7280; margin-bottom:16px;}
  table{width:100%; border-collapse:collapse; background:#fff; box-shadow:0 1px 2px rgba(0,0,0,.06); border-radius:12px; overflow:hidden;}
  th,td{padding:12px 14px; border-bottom:1px solid #eee; text-align:left; font-size:14px; vertical-align:top;}
  th{background:#f8fafc; color:#111827; font-weight:600;}
  tr:last-child td{border-bottom:none;}
  a{color:#2563eb; text-decoration:none;}
  a:hover{text-decoration:underline;}
  code{background:#f3f4f6; padding:2px 6px; border-radius:6px;}
</style>
</head>
<body>
<h1>XML Sitemap <span style="display:inline-block;font-size:12px;background:#eef2ff;color:#3730a3;padding:2px 8px;border-radius:999px;margin-left:6px;">RankLite</span></h1>
<div class="meta">URLs included in this sitemap.</div>
<table>
  <thead><tr><th>URL</th><th>Last Modified</th><th>Image</th></tr></thead>
  <tbody>
    <xsl:for-each select="/url:urlset/url:url">
      <tr>
        <td><a href="{url:loc}"><xsl:value-of select="url:loc"/></a></td>
        <td><xsl:value-of select="url:lastmod"/></td>
        <td>
          <xsl:for-each select="image:image">
            <div><code><xsl:value-of select="image:loc"/></code></div>
          </xsl:for-each>
        </td>
      </tr>
    </xsl:for-each>
  </tbody>
</table>
</body>
</html>
</xsl:template>
</xsl:stylesheet>
