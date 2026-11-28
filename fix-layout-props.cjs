const fs = require('fs');
const path = require('path');

function walkDir(dir, callback) {
    fs.readdirSync(dir).forEach(f => {
        let dirPath = path.join(dir, f);
        let isDirectory = fs.statSync(dirPath).isDirectory();
        isDirectory ? walkDir(dirPath, callback) : callback(dirPath);
    });
}

function processFile(filePath) {
    if (!filePath.endsWith('.tsx')) {
return;
}
    
    let content = fs.readFileSync(filePath, 'utf8');
    
    // Find commented out layoutProps line
    const regex = /\/\/\s*([a-zA-Z0-9_]+)\.layoutProps\s*=\s*\{/g;
    
    if (content.match(regex)) {
        content = content.replace(regex, "$1.layoutProps = {");
        fs.writeFileSync(filePath, content, 'utf8');
        console.log(`Fixed layoutProps in ${filePath}`);
    }
}

walkDir(path.join(__dirname, 'resources/js/pages/admin'), processFile);
