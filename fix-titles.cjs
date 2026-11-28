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
    
    // Look for <AdminLayout title={`... > where the > is at the end of the line (or followed by nothing but whitespace) and it is missing "}"
    // e.g. <AdminLayout title={`GRN ${grn.grn_number}>
    
    let changed = false;
    const lines = content.split('\n');

    for (let i = 0; i < lines.length; i++) {
        if (lines[i].includes('<AdminLayout title={`') && !lines[i].includes('}`}>')) {
            // Find the > at the end of the tag
            lines[i] = lines[i].replace(/>\s*$/, '}`}>');
            changed = true;
            console.log(`Fixed missing brace in ${filePath}`);
        }
    }
    
    if (changed) {
        fs.writeFileSync(filePath, lines.join('\n'), 'utf8');
    }
}

walkDir(path.join(__dirname, 'resources/js/pages/admin'), processFile);
